<?php

namespace App\Support\Payroll;

use App\Models\Karyawan;
use App\Models\SalaryAdjustmentHistory;
use App\Models\User;

class SalaryAdjustmentHistoryService
{
    /**
     * @param  array{gaji_pokok?: int|null, gaji_overtime?: int|null, thr_amount?: int|null, thr_period?: string|null}  $before
     */
    public function recordEmployeeEdit(Karyawan $employee, array $before, User $actor): ?SalaryAdjustmentHistory
    {
        $baseChanged = (int) ($before['gaji_pokok'] ?? 0) !== (int) ($employee->gaji_pokok ?? 0);
        $overtimeChanged = (int) ($before['gaji_overtime'] ?? 0) !== (int) ($employee->gaji_overtime ?? 0);
        $thrAmountChanged = (int) ($before['thr_amount'] ?? 0) !== (int) ($employee->thr_amount ?? 0);
        $thrPeriodChanged = ($before['thr_period'] ?? null) !== $employee->thr_period;

        if (! $baseChanged && ! $overtimeChanged && ! $thrAmountChanged && ! $thrPeriodChanged) {
            return null;
        }

        return SalaryAdjustmentHistory::query()->create([
            'karyawan_id' => $employee->id,
            'source' => 'employee_edit',
            'period_month' => $employee->thr_period ?: now()->format('Y-m'),
            'old_base_salary' => $before['gaji_pokok'] ?? null,
            'new_base_salary' => $employee->gaji_pokok,
            'base_salary_delta' => (int) ($employee->gaji_pokok ?? 0) - (int) ($before['gaji_pokok'] ?? 0),
            'old_overtime_salary' => $before['gaji_overtime'] ?? null,
            'new_overtime_salary' => $employee->gaji_overtime,
            'overtime_salary_delta' => (int) ($employee->gaji_overtime ?? 0) - (int) ($before['gaji_overtime'] ?? 0),
            'old_thr_amount' => $before['thr_amount'] ?? null,
            'new_thr_amount' => $employee->thr_amount,
            'old_thr_period' => $before['thr_period'] ?? null,
            'new_thr_period' => $employee->thr_period,
            'reason' => 'Perubahan manual data Employee',
            'created_by' => $actor->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function recordPeriodicAdjustment(
        Karyawan $employee,
        int $oldSalary,
        User $actor,
        string $reason,
        array $metadata = [],
        string $source = 'periodic_adjustment',
    ): ?SalaryAdjustmentHistory {
        $newSalary = (int) ($employee->gaji_pokok ?? 0);

        if ($oldSalary === $newSalary) {
            return null;
        }

        return SalaryAdjustmentHistory::query()->create([
            'karyawan_id' => $employee->id,
            'source' => $source,
            'period_month' => now()->format('Y-m'),
            'old_base_salary' => $oldSalary,
            'new_base_salary' => $newSalary,
            'base_salary_delta' => $newSalary - $oldSalary,
            'reason' => $reason,
            'raw_data' => $metadata,
            'created_by' => $actor->id,
        ]);
    }
}
