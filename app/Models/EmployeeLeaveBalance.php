<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'karyawan_id',
    'annual_leave_policy_id',
    'year',
    'entitlement_days',
    'carry_over_days',
    'adjustment_days',
    'used_days',
    'reserved_days',
])]
class EmployeeLeaveBalance extends Model
{
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'entitlement_days' => 'decimal:1',
            'carry_over_days' => 'decimal:1',
            'adjustment_days' => 'decimal:1',
            'used_days' => 'decimal:1',
            'reserved_days' => 'decimal:1',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }

    public function policy(): BelongsTo
    {
        return $this->belongsTo(AnnualLeavePolicy::class, 'annual_leave_policy_id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(LeaveBalanceAdjustment::class);
    }

    public function usages(): HasMany
    {
        return $this->hasMany(LeaveRequestLeaveUsage::class);
    }

    public function availableDays(): float
    {
        return round(
            (float) $this->entitlement_days
            + (float) $this->carry_over_days
            + (float) $this->adjustment_days
            - (float) $this->used_days
            - (float) $this->reserved_days,
            1,
        );
    }
}
