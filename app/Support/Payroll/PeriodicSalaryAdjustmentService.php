<?php

namespace App\Support\Payroll;

use App\Enums\KaryawanStatus;
use App\Enums\PayrollMethod;
use App\Models\Company;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\SalaryAdjustmentHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PeriodicSalaryAdjustmentService
{
    public const MINIMUM_SALARY = 2_200_000;

    public const EARLIEST_JOIN_DATE = '2026-04-01';

    public const TENURE_INCREMENTS = [
        3 => 100_000,
        4 => 200_000,
        5 => 300_000,
    ];

    public const EXCLUDED_DEPARTMENTS = [
        'Customs Affairs',
        'GA',
    ];

    public const UNDO_TTL_DAYS = 7;

    public function __construct(
        private readonly SalaryAdjustmentHistoryService $history,
    ) {}

    /**
     * @return array{
     *     tenure: int,
     *     search: string,
     *     company_id: int|null,
     *     directorate_id: int|null,
     *     department_id: int|null,
     *     jabatan_id: int|null
     * }
     */
    public function filtersFromRequest(Request $request): array
    {
        $tenure = (int) $request->input('periodic_tenure', 3);

        if (! array_key_exists($tenure, self::TENURE_INCREMENTS)) {
            $tenure = 3;
        }

        return [
            'tenure' => $tenure,
            'search' => trim((string) $request->input('periodic_search', '')),
            'company_id' => $this->nullableInteger($request->input('periodic_company')),
            'directorate_id' => $this->nullableInteger($request->input('periodic_directorate')),
            'department_id' => $this->nullableInteger($request->input('periodic_department')),
            'jabatan_id' => $this->nullableInteger($request->input('periodic_jabatan')),
        ];
    }

    /**
     * @return array{
     *     tenure_options: list<array{value: int, label: string}>,
     *     companies: list<array{value: int, label: string}>,
     *     directorates: list<array{value: int, label: string}>,
     *     departments: list<array{value: int, label: string}>,
     *     jabatans: list<array{value: int, label: string}>
     * }
     */
    public function options(): array
    {
        return [
            'tenure_options' => collect(self::TENURE_INCREMENTS)
                ->map(fn (int $increment, int $months): array => [
                    'value' => $months,
                    'label' => $months.' bulan',
                ])
                ->values()
                ->all(),
            'companies' => $this->optionsFrom(Company::class),
            'directorates' => $this->optionsFrom(Directorate::class),
            'departments' => $this->optionsFrom(Department::class),
            'jabatans' => $this->optionsFrom(Jabatan::class),
        ];
    }

    /**
     * @param  array{
     *     tenure: int,
     *     search: string,
     *     company_id: int|null,
     *     directorate_id: int|null,
     *     department_id: int|null,
     *     jabatan_id: int|null
     * }  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $recommendation = $this->recommendation($filters['tenure']);

        return $this->eligibleQuery($filters)
            ->orderByDesc('karyawans.nip')
            ->orderByDesc('karyawans.id')
            ->paginate(10, ['karyawans.*'], 'periodic_page')
            ->withQueryString()
            ->through(fn (Karyawan $employee): array => [
                'uuid' => $employee->uuid,
                'nip' => $employee->nip,
                'name' => $employee->nama,
                'company' => $employee->company?->name,
                'directorate' => $employee->directorate?->name,
                'department' => $employee->department?->name,
                'jabatan' => $employee->jabatan?->name,
                'status' => $employee->status_karyawan?->value,
                'payroll_method' => $employee->metode_penggajian?->label(),
                'joined_at' => $employee->tanggal_bergabung?->toDateString(),
                'tenure' => $employee->lamaBekerja(),
                'base_salary' => (int) $employee->gaji_pokok,
                'recommended_salary' => $recommendation,
            ]);
    }

    /**
     * @param  array{
     *     tenure: int,
     *     search: string,
     *     company_id: int|null,
     *     directorate_id: int|null,
     *     department_id: int|null,
     *     jabatan_id: int|null
     * }  $filters
     * @return array<string, mixed>
     */
    public function meta(array $filters): array
    {
        $period = $this->selectedPeriod($filters['tenure']);

        return [
            'recommendation' => $this->recommendation($filters['tenure']),
            'minimum_salary' => self::MINIMUM_SALARY,
            'period_month' => $period->format('Y-m'),
            'period_label' => $period->locale('id')->translatedFormat('F Y'),
            'earliest_join_date' => self::EARLIEST_JOIN_DATE,
            'excluded_departments' => self::EXCLUDED_DEPARTMENTS,
            'below_minimum_count' => $this->minimumEligibleQuery()->count(),
        ];
    }

    /**
     * @param  array{
     *     tenure: int,
     *     search: string,
     *     company_id: int|null,
     *     directorate_id: int|null,
     *     department_id: int|null,
     *     jabatan_id: int|null
     * }  $filters
     */
    public function increment(array $filters, User $actor, string $operationId): int
    {
        $reason = 'Kenaikan gaji berkala +Rp100.000';
        $recommendation = $this->recommendation($filters['tenure']);

        return DB::transaction(function () use (
            $filters,
            $actor,
            $operationId,
            $reason,
            $recommendation,
        ): int {
            $employees = $this->eligibleQuery($filters)
                ->lockForUpdate()
                ->get();
            $changed = 0;

            foreach ($employees as $employee) {
                $oldSalary = (int) ($employee->gaji_pokok ?? 0);
                $newSalary = $oldSalary + 100_000;
                $employee->update([
                    'gaji_pokok' => $newSalary,
                    'tanggal_update' => now()->toDateString(),
                ]);
                $this->history->recordPeriodicAdjustment(
                    $employee->refresh(),
                    $oldSalary,
                    $actor,
                    $reason,
                    [
                        'action' => 'increment_100k',
                        'operation_id' => $operationId,
                        'tenure' => $filters['tenure'],
                        'recommended_salary' => $recommendation,
                    ],
                );
                $changed++;
            }

            return $changed;
        });
    }

    /**
     * @param  array{
     *     tenure: int,
     *     search: string,
     *     company_id: int|null,
     *     directorate_id: int|null,
     *     department_id: int|null,
     *     jabatan_id: int|null
     * }  $filters
     */
    public function updateSalary(
        Karyawan $employee,
        array $filters,
        int $newSalary,
        User $actor,
        string $operationId,
    ): bool {
        $recommendation = $this->recommendation($filters['tenure']);

        return DB::transaction(function () use (
            $employee,
            $filters,
            $newSalary,
            $actor,
            $operationId,
            $recommendation,
        ): bool {
            /** @var Karyawan|null $eligibleEmployee */
            $eligibleEmployee = $this->eligibleQuery($filters)
                ->whereKey($employee->id)
                ->lockForUpdate()
                ->first();

            if ($eligibleEmployee === null) {
                throw ValidationException::withMessages([
                    'new_salary' => 'Karyawan tidak termasuk dalam daftar rekomendasi gaji saat ini.',
                ]);
            }

            $oldSalary = (int) ($eligibleEmployee->gaji_pokok ?? 0);

            if ($newSalary < $oldSalary || $newSalary > $recommendation) {
                throw ValidationException::withMessages([
                    'new_salary' => 'Gaji baru harus berada di antara gaji saat ini dan gaji rekomendasi.',
                ]);
            }

            if ($newSalary === $oldSalary) {
                return false;
            }

            $eligibleEmployee->update([
                'gaji_pokok' => $newSalary,
                'tanggal_update' => now()->toDateString(),
            ]);
            $this->history->recordPeriodicAdjustment(
                $eligibleEmployee->refresh(),
                $oldSalary,
                $actor,
                'Penyesuaian gaji individual dari rekomendasi gaji',
                [
                    'action' => 'individual_edit',
                    'operation_id' => $operationId,
                    'tenure' => $filters['tenure'],
                    'recommended_salary' => $recommendation,
                ],
            );

            return true;
        });
    }

    public function adjustMinimum(User $actor, string $operationId): int
    {
        return DB::transaction(function () use ($actor, $operationId): int {
            $employees = $this->minimumEligibleQuery()
                ->lockForUpdate()
                ->get();
            $changed = 0;

            foreach ($employees as $employee) {
                $oldSalary = (int) ($employee->gaji_pokok ?? 0);
                $employee->update([
                    'gaji_pokok' => self::MINIMUM_SALARY,
                    'tanggal_update' => now()->toDateString(),
                ]);
                $this->history->recordPeriodicAdjustment(
                    $employee->refresh(),
                    $oldSalary,
                    $actor,
                    'Penyesuaian ke gaji minimum Rp2.200.000',
                    [
                        'action' => 'minimum_salary',
                        'operation_id' => $operationId,
                        'minimum_salary' => self::MINIMUM_SALARY,
                    ],
                );
                $changed++;
            }

            return $changed;
        });
    }

    public function undo(string $operationId, User $actor): int
    {
        return DB::transaction(function () use ($operationId, $actor): int {
            $histories = SalaryAdjustmentHistory::query()
                ->where('source', 'periodic_adjustment')
                ->where('raw_data->operation_id', $operationId)
                ->orderBy('id')
                ->get();

            if ($histories->isEmpty()) {
                throw ValidationException::withMessages([
                    'undo' => 'Operasi penyesuaian tidak ditemukan atau sudah dibatalkan.',
                ]);
            }

            $operationStartedAt = $histories
                ->sortBy('created_at')
                ->first()
                ->created_at;

            if ($operationStartedAt->addDays(self::UNDO_TTL_DAYS)->lte(now())) {
                throw ValidationException::withMessages([
                    'undo' => 'Batas waktu undo 7 hari sudah berakhir.',
                ]);
            }

            if ($histories->contains(
                fn (SalaryAdjustmentHistory $history): bool => filled($history->raw_data['undone_at'] ?? null),
            )) {
                throw ValidationException::withMessages([
                    'undo' => 'Operasi ini sudah pernah dibatalkan.',
                ]);
            }

            $employees = Karyawan::query()
                ->whereIn('id', $histories->pluck('karyawan_id'))
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($histories as $history) {
                /** @var Karyawan|null $employee */
                $employee = $employees->get($history->karyawan_id);

                if (
                    $employee === null
                    || $history->old_base_salary === null
                    || $history->new_base_salary === null
                    || (int) $employee->gaji_pokok !== $history->new_base_salary
                ) {
                    throw ValidationException::withMessages([
                        'undo' => 'Undo dibatalkan karena gaji salah satu karyawan sudah berubah setelah operasi.',
                    ]);
                }
            }

            $undoneAt = now();

            foreach ($histories as $history) {
                /** @var Karyawan $employee */
                $employee = $employees->get($history->karyawan_id);
                $currentSalary = (int) $employee->gaji_pokok;
                $employee->update([
                    'gaji_pokok' => $history->old_base_salary,
                    'tanggal_update' => $undoneAt->toDateString(),
                ]);
                $this->history->recordPeriodicAdjustment(
                    $employee->refresh(),
                    $currentSalary,
                    $actor,
                    'Undo '.$history->reason,
                    [
                        'action' => 'undo',
                        'operation_id' => $operationId.'-undo-'.Str::uuid(),
                        'undone_operation_id' => $operationId,
                    ],
                    'periodic_undo',
                );
                $rawData = $history->raw_data ?? [];
                $rawData['undone_at'] = $undoneAt->toIso8601String();
                $rawData['undone_by'] = $actor->id;
                $history->update(['raw_data' => $rawData]);
            }

            return $histories->count();
        });
    }

    /**
     * @param  array{
     *     tenure: int,
     *     search: string,
     *     company_id: int|null,
     *     directorate_id: int|null,
     *     department_id: int|null,
     *     jabatan_id: int|null
     * }  $filters
     */
    public function exportEmployees(array $filters): Collection
    {
        return $this->eligibleQuery($filters)
            ->orderByDesc('karyawans.nip')
            ->orderByDesc('karyawans.id')
            ->get();
    }

    public function recommendation(int $tenure): int
    {
        return self::MINIMUM_SALARY
            + (self::TENURE_INCREMENTS[$tenure] ?? self::TENURE_INCREMENTS[3]);
    }

    /**
     * @param  array{
     *     tenure: int,
     *     search: string,
     *     company_id: int|null,
     *     directorate_id: int|null,
     *     department_id: int|null,
     *     jabatan_id: int|null
     * }  $filters
     */
    private function eligibleQuery(array $filters): Builder
    {
        $period = $this->selectedPeriod($filters['tenure']);
        $recommendation = $this->recommendation($filters['tenure']);
        $excludedDepartmentIds = Department::query()
            ->whereIn('name', self::EXCLUDED_DEPARTMENTS)
            ->pluck('id');

        return Karyawan::query()
            ->with([
                'company:id,name',
                'directorate:id,name',
                'department:id,name',
                'jabatan:id,name',
            ])
            ->whereMonth('tanggal_bergabung', $period->month)
            ->whereDate('tanggal_bergabung', '>=', self::EARLIEST_JOIN_DATE)
            ->where('gaji_pokok', '>', 0)
            ->where('gaji_pokok', '<', $recommendation)
            ->where('metode_penggajian', PayrollMethod::Hourly->value)
            ->whereIn('status_karyawan', [
                KaryawanStatus::Pkwt->value,
                KaryawanStatus::Pkwtt->value,
            ])
            ->when(
                $excludedDepartmentIds->isNotEmpty(),
                fn (Builder $query): Builder => $query->whereNotIn(
                    'department_id',
                    $excludedDepartmentIds,
                ),
            )
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $query->where(function (Builder $query) use ($filters): void {
                    $query->where('nama', 'like', '%'.$filters['search'].'%')
                        ->orWhere('nip', 'like', '%'.$filters['search'].'%');
                });
            })
            ->when(
                $filters['company_id'] !== null,
                fn (Builder $query): Builder => $query->where(
                    'company_id',
                    $filters['company_id'],
                ),
            )
            ->when(
                $filters['directorate_id'] !== null,
                fn (Builder $query): Builder => $query->where(
                    'directorate_id',
                    $filters['directorate_id'],
                ),
            )
            ->when(
                $filters['department_id'] !== null,
                fn (Builder $query): Builder => $query->where(
                    'department_id',
                    $filters['department_id'],
                ),
            )
            ->when(
                $filters['jabatan_id'] !== null,
                fn (Builder $query): Builder => $query->where(
                    'jabatan_id',
                    $filters['jabatan_id'],
                ),
            );
    }

    private function minimumEligibleQuery(): Builder
    {
        return Karyawan::query()
            ->whereIn('status_karyawan', [
                KaryawanStatus::Pkwt->value,
                KaryawanStatus::Pkwtt->value,
                KaryawanStatus::Dirumahkan->value,
            ])
            ->where('gaji_pokok', '>', 0)
            ->where('gaji_pokok', '<', self::MINIMUM_SALARY);
    }

    private function selectedPeriod(int $tenure): CarbonImmutable
    {
        return CarbonImmutable::now()
            ->startOfMonth()
            ->subMonths($tenure + 1);
    }

    private function nullableInteger(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     * @param  class-string<TModel>  $model
     * @return list<array{value: int, label: string}>
     */
    private function optionsFrom(string $model): array
    {
        return $model::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn ($record): array => [
                'value' => $record->id,
                'label' => $record->name,
            ])
            ->all();
    }
}
