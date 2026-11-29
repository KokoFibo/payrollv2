<?php

namespace App\Support\Payroll;

use App\Models\Karyawan;
use App\Models\User;
use App\Support\PayrollAuditService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class EmployeeFileRepairService
{
    public function __construct(
        private readonly PayrollAuditService $audit,
    ) {}

    /**
     * @return array{
     *     total_files: int,
     *     connected_files: int,
     *     orphan_files: int,
     *     candidate_files: int,
     *     correctly_mapped_files: int,
     *     unmatched_reference_files: int,
     *     ambiguous_reference_count: int,
     *     ambiguous_references: list<array{
     *         reference: string,
     *         employee_count: int,
     *         employees: list<array{id: int, nip: string|null, nama: string|null}>
     *     }>,
     *     conflict_count: int,
     *     conflicts: list<array<string, mixed>>
     * }
     */
    public function preview(): array
    {
        return $this->analyze()['summary'];
    }

    /**
     * @return array{
     *     repaired: int,
     *     total_files: int,
     *     connected_files: int,
     *     orphan_files: int,
     *     unmatched_reference_files: int
     * }
     */
    public function repair(User $user): array
    {
        $analysis = $this->analyze();
        $summary = $analysis['summary'];

        if ($summary['ambiguous_reference_count'] > 0) {
            throw new \RuntimeException(
                "{$summary['ambiguous_reference_count']} id_file_karyawan dipakai oleh lebih dari satu karyawan. Periksa rincian pada Preview Mapping.",
            );
        }

        if ($summary['conflict_count'] > 0) {
            throw new \RuntimeException(
                'Ada konflik source_file_id pada karyawan tujuan. Perbaiki dokumen konflik terlebih dahulu.',
            );
        }

        $repaired = DB::transaction(function (): int {
            return DB::update(<<<'SQL'
                UPDATE employee_files AS files
                INNER JOIN karyawans AS employees
                    ON employees.id_file_karyawan =
                       SUBSTRING_INDEX(SUBSTRING_INDEX(TRIM(files.path), '/', 3), '/', -1)
                SET files.karyawan_id = employees.id
                WHERE files.karyawan_id <> employees.id
            SQL);
        });

        $after = $this->analyze()['summary'];

        $this->audit->record(
            eventType: 'employee_file_mapping_repaired',
            subjectType: 'employee_file',
            subjectId: null,
            subjectLabel: 'Perbaikan mapping dokumen karyawan',
            metadata: [
                'repaired' => $repaired,
                ...$after,
            ],
            actor: $user,
        );

        return [
            'repaired' => $repaired,
            'total_files' => $after['total_files'],
            'connected_files' => $after['connected_files'],
            'orphan_files' => $after['orphan_files'],
            'unmatched_reference_files' => $after['unmatched_reference_files'],
        ];
    }

    /**
     * @return array{
     *     checked: int,
     *     existing: int,
     *     url_ready: int,
     *     samples: list<array{path: string, exists: bool, url_ready: bool, error: string|null}>
     * }
     */
    public function diagnoseStorage(): array
    {
        $files = DB::table('employee_files')
            ->orderByDesc('id')
            ->limit(10)
            ->get(['path']);
        $disk = Storage::disk('payroll_s3');
        $existing = 0;
        $urlReady = 0;
        $samples = [];

        foreach ($files as $file) {
            $pathExists = false;
            $signedUrlWorks = false;
            $error = null;

            try {
                $pathExists = $disk->exists($file->path);

                if ($pathExists) {
                    $disk->temporaryUrl($file->path, now()->addMinute());
                    $signedUrlWorks = true;
                    $urlReady++;
                }
            } catch (Throwable $exception) {
                $error = $exception->getMessage();
            }

            if ($pathExists) {
                $existing++;
            }

            $samples[] = [
                'path' => $file->path,
                'exists' => $pathExists,
                'url_ready' => $signedUrlWorks,
                'error' => $error,
            ];
        }

        return [
            'checked' => $files->count(),
            'existing' => $existing,
            'url_ready' => $urlReady,
            'samples' => $samples,
        ];
    }

    /**
     * @return array{
     *     summary: array{
     *         total_files: int,
     *         connected_files: int,
     *         orphan_files: int,
     *         candidate_files: int,
     *         correctly_mapped_files: int,
     *         unmatched_reference_files: int,
     *         ambiguous_reference_count: int,
     *         ambiguous_references: list<array{
     *             reference: string,
     *             employee_count: int,
     *             employees: list<array{id: int, nip: string|null, nama: string|null}>
     *         }>,
     *         conflict_count: int,
     *         conflicts: list<array<string, mixed>>
     *     }
     * }
     */
    private function analyze(): array
    {
        $employeesByReference = Karyawan::withoutGlobalScopes()
            ->whereNotNull('id_file_karyawan')
            ->where('id_file_karyawan', '!=', '')
            ->get(['id', 'nip', 'nama', 'id_file_karyawan'])
            ->groupBy(fn (Karyawan $employee): string => $this->normalizeReference(
                (string) $employee->id_file_karyawan,
            ));
        $ambiguousReferences = $employeesByReference
            ->filter(fn (Collection $employees): bool => $employees->count() > 1);
        $ambiguousReferenceDetails = $ambiguousReferences
            ->take(100)
            ->map(fn (Collection $employees, string $reference): array => [
                'reference' => $reference,
                'employee_count' => $employees->count(),
                'employees' => $employees
                    ->take(10)
                    ->map(fn (Karyawan $employee): array => [
                        'id' => (int) $employee->id,
                        'nip' => $employee->nip !== null ? (string) $employee->nip : null,
                        'nama' => $employee->nama !== null ? (string) $employee->nama : null,
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
        $files = DB::table('employee_files')
            ->orderBy('id')
            ->get(['id', 'karyawan_id', 'path', 'source_file_id']);
        $connectedFiles = DB::table('employee_files as files')
            ->join('karyawans as employees', 'employees.id', '=', 'files.karyawan_id')
            ->count();
        $occupiedSourceFiles = $files
            ->filter(fn (object $file): bool => $file->source_file_id !== null)
            ->mapWithKeys(fn (object $file): array => [
                $file->karyawan_id.'|'.$file->source_file_id => (int) $file->id,
            ]);
        $candidateSourceFiles = [];
        $candidateFiles = 0;
        $correctlyMappedFiles = 0;
        $unmatchedReferenceFiles = 0;
        $conflicts = [];

        foreach ($files as $file) {
            $reference = $this->pathReference((string) $file->path);

            if ($reference === null) {
                $unmatchedReferenceFiles++;

                continue;
            }

            $employees = $employeesByReference->get($reference);
            $employee = $employees?->first();

            if (! $employee instanceof Karyawan) {
                $unmatchedReferenceFiles++;

                continue;
            }

            if ((int) $file->karyawan_id === (int) $employee->id) {
                $correctlyMappedFiles++;

                continue;
            }

            $candidateFiles++;

            if ($file->source_file_id === null) {
                continue;
            }

            $targetKey = $employee->id.'|'.$file->source_file_id;
            $occupiedBy = $occupiedSourceFiles->get($targetKey);

            if (
                isset($candidateSourceFiles[$targetKey])
                || ($occupiedBy !== null && $occupiedBy !== (int) $file->id)
            ) {
                if (count($conflicts) < 100) {
                    $conflicts[] = [
                        'file_id' => $file->id,
                        'current_employee_id' => $file->karyawan_id,
                        'target_employee_id' => $employee->id,
                        'target_nip' => $employee->nip,
                        'target_name' => $employee->nama,
                        'source_file_id' => $file->source_file_id,
                        'path' => $file->path,
                    ];
                }
            }

            $candidateSourceFiles[$targetKey] = (int) $file->id;
        }

        return [
            'summary' => [
                'total_files' => $files->count(),
                'connected_files' => $connectedFiles,
                'orphan_files' => $files->count() - $connectedFiles,
                'candidate_files' => $candidateFiles,
                'correctly_mapped_files' => $correctlyMappedFiles,
                'unmatched_reference_files' => $unmatchedReferenceFiles,
                'ambiguous_reference_count' => $ambiguousReferences->count(),
                'ambiguous_references' => $ambiguousReferenceDetails,
                'conflict_count' => count($conflicts),
                'conflicts' => $conflicts,
            ],
        ];
    }

    private function pathReference(string $path): ?string
    {
        $segments = array_values(array_filter(
            explode('/', trim($path)),
            fn (string $segment): bool => $segment !== '',
        ));

        if (
            count($segments) < 4
            || Str::lower($segments[0]) !== 'employees'
            || trim($segments[2]) === ''
        ) {
            return null;
        }

        return $this->normalizeReference($segments[2]);
    }

    private function normalizeReference(string $reference): string
    {
        return Str::lower(trim($reference));
    }
}
