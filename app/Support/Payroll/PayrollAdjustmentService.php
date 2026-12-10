<?php

namespace App\Support\Payroll;

use App\Models\PayrollAdjustment;
use App\Models\PayrollAdjustmentApplication;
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

        $periodMonth = $this->periodMonth($period);
        $adjustments = PayrollAdjustment::query()
            ->whereIn('karyawan_id', $employeeIds)
            ->where('is_active', true)
            ->whereDate('start_date', '<=', $period->end_date)
            ->where(function ($query) use ($period): void {
                $query->whereNull('end_date')
                    ->orWhereDate('end_date', '>=', $period->start_date);
            })
            ->orderBy('name')
            ->get();
        $applications = PayrollAdjustmentApplication::query()
            ->whereIn('payroll_adjustment_id', $adjustments->pluck('id'))
            ->get(['payroll_adjustment_id', 'period_month', 'application_key']);

        if ($applications->isEmpty()) {
            return $adjustments
                ->filter(fn (PayrollAdjustment $adjustment): bool => $this->isApplicable(
                    $adjustment,
                    $period,
                ))
                ->groupBy('karyawan_id');
        }

        return $adjustments
            ->filter(function (PayrollAdjustment $adjustment) use ($applications, $period): bool {
                if (! $this->isApplicable($adjustment, $period)) {
                    return false;
                }

                $periodMonth = $this->periodMonth($period);
                $applicationKey = $this->applicationKey($adjustment, $period);
                $alreadyApplied = $applications->contains(
                    fn (PayrollAdjustmentApplication $application): bool => (
                        (int) $application->payroll_adjustment_id === (int) $adjustment->id
                        && (
                            $application->application_key === $applicationKey
                            || (
                                $application->application_key === null
                                && $application->period_month === $periodMonth
                            )
                        )
                    ),
                );

                if ($adjustment->schedule_type === 'one_time') {
                    $alreadyApplied = $applications->contains(
                        fn (PayrollAdjustmentApplication $application): bool => (
                            (int) $application->payroll_adjustment_id === (int) $adjustment->id
                        ),
                    );
                }

                return ! $alreadyApplied;
            })
            ->groupBy('karyawan_id');
    }

    public function periodMonth(PayrollPeriod $period): string
    {
        return $period->period_month ?: $period->start_date->format('Y-m');
    }

    public function applicationKey(PayrollAdjustment $adjustment, PayrollPeriod $period): string
    {
        $periodMonth = $this->periodMonth($period);

        return $adjustment->schedule_type === 'annual'
            ? 'ANNUAL-'.substr($periodMonth, 0, 4)
            : $periodMonth;
    }

    private function isApplicable(PayrollAdjustment $adjustment, PayrollPeriod $period): bool
    {
        $periodMonth = $this->periodMonth($period);

        return match ($adjustment->schedule_type) {
            'one_time' => $adjustment->start_date->betweenIncluded(
                $period->start_date,
                $period->end_date,
            ),
            'annual' => ($adjustment->payout_period ?: $adjustment->start_date->format('Y-m'))
                === $periodMonth,
            'recurring' => true,
            default => false,
        };
    }
}
