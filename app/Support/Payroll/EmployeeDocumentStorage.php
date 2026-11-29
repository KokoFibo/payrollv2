<?php

namespace App\Support\Payroll;

use App\Models\Karyawan;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EmployeeDocumentStorage
{
    /**
     * @var array<string, string>
     */
    private const FilenameTypeAliases = [
        'kartu-keluarga' => 'kk',
        'kartu_keluarga' => 'kk',
        'pas-foto' => 'pasfoto',
        'pas_foto' => 'pasfoto',
        'transkrip-nilai' => 'nilai',
        'transkrip_nilai' => 'nilai',
    ];

    /**
     * @return list<array{
     *     id: string,
     *     type: string,
     *     type_label: string,
     *     original_name: string,
     *     mime_type: string,
     *     file_size: int|null,
     *     url: string|null,
     *     source: string,
     *     editable: bool
     * }>
     */
    public function listFor(Karyawan $employee): array
    {
        $reference = $this->employeeReference($employee);

        return Cache::remember(
            $this->cacheKey($reference),
            now()->addMinutes(5),
            function () use ($reference): array {
                $disk = $this->disk();
                $paths = [];

                foreach ($this->directories($reference) as $directory) {
                    foreach ($disk->allFiles($directory) as $path) {
                        $paths[$path] = true;
                    }
                }

                $documents = array_map(
                    fn (string $path): array => $this->documentMetadata($disk, $path),
                    array_keys($paths),
                );
                usort(
                    $documents,
                    fn (array $left, array $right): int => [$left['type'], $left['original_name']]
                        <=> [$right['type'], $right['original_name']],
                );

                return $documents;
            },
        );
    }

    public function countByType(Karyawan $employee, string $type): int
    {
        return collect($this->listFor($employee))
            ->where('type', $type)
            ->count();
    }

    public function forgetFor(Karyawan $employee): void
    {
        Cache::forget($this->cacheKey($this->employeeReference($employee)));
    }

    /**
     * @return array{
     *     id: string,
     *     type: string,
     *     type_label: string,
     *     original_name: string,
     *     mime_type: string,
     *     file_size: int|null,
     *     url: string|null,
     *     source: string,
     *     editable: bool
     * }
     */
    public function store(
        UploadedFile $upload,
        string $type,
        Karyawan $employee,
    ): array {
        $reference = $this->employeeReference($employee);
        $extension = mb_strtolower($upload->extension() ?: 'bin');
        $sequence = $this->nextSequence($employee, $type);
        $filename = sprintf('%s-%02d.%s', $type, $sequence, $extension);
        $directory = $this->uploadDirectory($reference);
        $path = $this->disk()->putFileAs(
            $directory,
            $upload,
            $filename,
            ['visibility' => config('payroll.files.visibility', 'private')],
        );

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('Dokumen karyawan gagal disimpan ke bucket lama.');
        }

        Cache::forget($this->cacheKey($reference));

        return $this->documentMetadata($this->disk(), $path);
    }

    private function nextSequence(Karyawan $employee, string $type): int
    {
        $sequences = collect($this->listFor($employee))
            ->where('type', $type)
            ->map(function (array $document): int {
                $stem = pathinfo($document['original_name'], PATHINFO_FILENAME);

                return preg_match('/-(\d+)$/', $stem, $matches) === 1
                    ? (int) $matches[1]
                    : 0;
            });

        return max(1, ((int) $sequences->max()) + 1);
    }

    /**
     * @return list<string>
     */
    private function directories(string $reference): array
    {
        $prefix = trim((string) config('payroll.files.legacy_prefix', 'Applicants'), '/');
        $companyCode = trim((string) config('payroll.company_code', 'factory'), '/');

        return array_values(array_unique([
            "{$prefix}/{$reference}",
            "{$prefix}/{$companyCode}/{$reference}",
            "employees/{$companyCode}/{$reference}",
        ]));
    }

    private function uploadDirectory(string $reference): string
    {
        $prefix = trim((string) config('payroll.files.legacy_prefix', 'Applicants'), '/');

        return "{$prefix}/{$reference}";
    }

    /**
     * @return array{
     *     id: string,
     *     type: string,
     *     type_label: string,
     *     original_name: string,
     *     mime_type: string,
     *     file_size: int|null,
     *     url: string|null,
     *     source: string,
     *     editable: bool
     * }
     */
    private function documentMetadata(Filesystem $disk, string $path): array
    {
        $filename = basename($path);
        $extension = mb_strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $type = $this->documentType($filename);
        $url = null;

        try {
            $url = config('payroll.files.visibility', 'private') === 'private'
                ? $disk->temporaryUrl(
                    $path,
                    now()->addMinutes((int) config('payroll.files.url_ttl_minutes', 10)),
                )
                : $disk->url($path);
        } catch (Throwable $exception) {
            report($exception);
        }

        try {
            $size = $disk->size($path);
        } catch (Throwable) {
            $size = null;
        }

        return [
            'id' => $path,
            'type' => $type,
            'type_label' => (string) config(
                "payroll.applicant_document_labels.{$type}",
                $type === 'lainnya' ? 'Dokumen Lainnya' : ucfirst($type),
            ),
            'original_name' => $filename,
            'mime_type' => $this->mimeType($extension),
            'file_size' => $size,
            'url' => $url,
            'source' => 'legacy_bucket',
            'editable' => false,
        ];
    }

    private function documentType(string $filename): string
    {
        $stem = mb_strtolower(pathinfo($filename, PATHINFO_FILENAME));
        $type = str_contains($stem, '-') ? strstr($stem, '-', true) : $stem;
        $type = $type ?: $stem;
        $type = self::FilenameTypeAliases[$type] ?? $type;

        return array_key_exists($type, (array) config('payroll.employee_documents', []))
            ? $type
            : 'lainnya';
    }

    private function mimeType(string $extension): string
    {
        return match ($extension) {
            'pdf' => 'application/pdf',
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => 'application/octet-stream',
        };
    }

    private function employeeReference(Karyawan $employee): string
    {
        $reference = preg_replace(
            '/[^A-Za-z0-9_-]/',
            '_',
            trim((string) $employee->id_file_karyawan),
        );

        if ($reference === null || $reference === '') {
            throw new RuntimeException('id_file_karyawan karyawan belum tersedia.');
        }

        return $reference;
    }

    private function cacheKey(string $reference): string
    {
        return 'employee_documents:'.sha1(
            config('filesystems.disks.payroll_s3.bucket').'|'.$reference,
        );
    }

    private function disk(): Filesystem
    {
        return Storage::disk('payroll_s3');
    }
}
