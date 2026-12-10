<?php

namespace App\Support\Attendance;

use App\Models\AnnualLeavePolicy;
use App\Models\EmployeeLeaveBalance;
use App\Models\Karyawan;
use App\Models\LeaveBalanceAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveRequestLeaveUsage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnnualLeaveService
{
    /**
     * @param  Collection<int, CarbonImmutable>  $workingDates
     * @return array{
     *     use_annual_leave: bool,
     *     payroll_status: string,
     *     annual_leave_days: float,
     *     unpaid_absence_days: float,
     *     balance_year: int|null,
     *     paid_dates: list<string>,
     *     unpaid_dates: list<string>,
     *     usages: list<array{balance: EmployeeLeaveBalance, days: float}>
     * }
     */
    public function prepareUsage(
        Karyawan $employee,
        bool $requested,
        Collection $workingDates,
        ?User $actor,
    ): array {
        $workingDates = $workingDates
            ->sortBy(fn (CarbonImmutable $date): int => $date->timestamp)
            ->values();

        if (! $requested) {
            return [
                'use_annual_leave' => false,
                'payroll_status' => 'unpaid',
                'annual_leave_days' => 0.0,
                'unpaid_absence_days' => round((float) $workingDates->count(), 1),
                'balance_year' => null,
                'paid_dates' => [],
                'unpaid_dates' => $workingDates->map->toDateString()->all(),
                'usages' => [],
            ];
        }

        $usageByBalance = [];
        $paidDates = [];
        $unpaidDates = [];

        foreach ($workingDates as $date) {
            $balance = $this->balanceFor($employee, $date->year, $actor);
            $usedFromBalance = $usageByBalance[$balance->id]['days'] ?? 0;
            $availableForDate = $balance->availableDays() - $usedFromBalance;

            if ($availableForDate >= 1) {
                $paidDates[] = $date->toDateString();
                $usageByBalance[$balance->id] ??= [
                    'balance' => $balance,
                    'days' => 0.0,
                ];
                $usageByBalance[$balance->id]['days'] += 1.0;
            } else {
                $unpaidDates[] = $date->toDateString();
            }
        }

        $usages = array_values($usageByBalance);
        $paidDays = count($paidDates);
        $unpaidDays = count($unpaidDates);

        return [
            'use_annual_leave' => true,
            'payroll_status' => match (true) {
                $paidDays === 0 => 'unpaid',
                $unpaidDays === 0 => 'paid',
                default => 'partial',
            },
            'annual_leave_days' => round((float) $paidDays, 1),
            'unpaid_absence_days' => round((float) $unpaidDays, 1),
            'balance_year' => $usages === [] ? null : (int) $usages[0]['balance']->year,
            'paid_dates' => $paidDates,
            'unpaid_dates' => $unpaidDates,
            'usages' => $usages,
        ];
    }

    /**
     * @param  array{use_annual_leave: bool, payroll_status: string, annual_leave_days: float, unpaid_absence_days: float, balance_year: int|null, paid_dates: list<string>, unpaid_dates: list<string>, usages: list<array{balance: EmployeeLeaveBalance, days: float}>}  $plan
     */
    public function applyUsage(LeaveRequest $leaveRequest, array $plan): void
    {
        foreach ($plan['usages'] as $usage) {
            LeaveRequestLeaveUsage::query()->create([
                'leave_request_id' => $leaveRequest->id,
                'employee_leave_balance_id' => $usage['balance']->id,
                'days' => $usage['days'],
            ]);
            $usage['balance']->increment('used_days', $usage['days']);
        }

        $leaveRequest->update([
            'use_annual_leave' => $plan['use_annual_leave'],
            'annual_leave_days' => $plan['annual_leave_days'],
            'unpaid_absence_days' => $plan['unpaid_absence_days'],
            'payroll_status' => $plan['payroll_status'],
            'balance_year' => $plan['balance_year'],
        ]);
    }

    public function releaseUsage(LeaveRequest $leaveRequest): void
    {
        $leaveRequest->loadMissing('leaveUsages.balance');

        foreach ($leaveRequest->leaveUsages as $usage) {
            $usage->balance?->decrement('used_days', $usage->days);
            $usage->delete();
        }
    }

    public function balanceFor(Karyawan $employee, int $year, ?User $actor = null): EmployeeLeaveBalance
    {
        return $this->balanceForInternal($employee, $year, $actor, []);
    }

    public function adjustBalance(
        Karyawan $employee,
        int $year,
        float $days,
        string $reason,
        User $actor,
    ): EmployeeLeaveBalance {
        return DB::transaction(function () use ($employee, $year, $days, $reason, $actor): EmployeeLeaveBalance {
            $balance = $this->balanceFor($employee, $year, $actor);

            if ($days < 0 && abs($days) > $balance->availableDays()) {
                throw ValidationException::withMessages([
                    'days' => 'Koreksi tidak boleh membuat saldo cuti menjadi negatif.',
                ]);
            }

            $balance->increment('adjustment_days', $days);
            LeaveBalanceAdjustment::query()->create([
                'employee_leave_balance_id' => $balance->id,
                'days' => $days,
                'reason' => $reason,
                'created_by' => $actor->id,
            ]);

            return $balance->refresh();
        });
    }

    /**
     * @param  array<int, true>  $visitedYears
     */
    private function balanceForInternal(
        Karyawan $employee,
        int $year,
        ?User $actor,
        array $visitedYears,
    ): EmployeeLeaveBalance {
        $existing = EmployeeLeaveBalance::query()
            ->where('karyawan_id', $employee->id)
            ->where('year', $year)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $policy = AnnualLeavePolicy::query()->where('year', $year)->first();

        if ($policy === null) {
            throw ValidationException::withMessages([
                'use_annual_leave' => "Kebijakan cuti tahunan {$year} belum dibuat oleh Developer.",
            ]);
        }

        $carryOver = 0.0;
        $visitedYears[$year] = true;
        $previousPolicy = AnnualLeavePolicy::query()->where('year', $year - 1)->first();

        if ($previousPolicy !== null && ! isset($visitedYears[$year - 1])) {
            $previousBalance = $this->balanceForInternal(
                $employee,
                $year - 1,
                $actor,
                $visitedYears,
            );
            $carryOver = min(
                max(0, $previousBalance->availableDays()),
                (float) $policy->carry_over_max_days,
            );
        }

        return EmployeeLeaveBalance::query()->create([
            'karyawan_id' => $employee->id,
            'annual_leave_policy_id' => $policy->id,
            'year' => $year,
            'entitlement_days' => $policy->entitlement_days,
            'carry_over_days' => $carryOver,
            'adjustment_days' => 0,
            'used_days' => 0,
            'reserved_days' => 0,
        ]);
    }
}
