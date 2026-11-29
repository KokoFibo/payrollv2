<?php

namespace App\Support\Payroll;

use App\Models\PayrollAdjustment;
use App\Models\PayrollPeriod;
use Illuminate\Support\Collection;

class PayrollAdjustmentService
{
    /**
     * @param  list<int>  $employeeIds
     * @return Collection<int, Collection<int, PayrollAdjustment>>
     */
    public function eligibleForPeriod(array $employeeIds, PayrollPeriod $period): Collection
    {
        if ($employeeIds === []) {
            return collect();
        }

        $periodMonth = $period->start_date->format('Y-m');
        $appliedAdjustmentIds = PayrollAdjustment::query()
            ->whereIn('karyawan_id', $employeeIds)
            ->whereHas(
                'applications',
                fn ($query) => $query->where('period_month', $periodMonth),
            )
            ->pluck('id')
            ->all();

        return PayrollAdjustment::query()
            ->whereIn('karyawan_id', $employeeIds)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $period->end_date)
            ->where(function ($query) use ($period): void {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $period->start_date);
            })
            ->when(
                $appliedAdjustmentIds !== [],
                fn ($query) => $query->whereNotIn('id', $appliedAdjustmentIds),
            )
            ->orderBy('name')
            ->get()
            ->groupBy('karyawan_id');
    }

    public function periodMonth(PayrollPeriod $period): string
    {
        return $period->start_date->format('Y-m');
    }
}
