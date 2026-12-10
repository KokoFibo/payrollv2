<?php

namespace App\Models;

use App\Support\PayrollEmployeeScope;
use Carbon\CarbonImmutable;
use Database\Factories\PayrollAdjustmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'karyawan_id',
    'payroll_variable_id',
    'type',
    'name',
    'amount',
    'schedule_type',
    'payout_period',
    'start_date',
    'end_date',
    'is_active',
    'notes',
    'created_by',
    'updated_by',
    'source_type',
    'source_id',
    'source_field',
])]
class PayrollAdjustment extends Model
{
    /** @use HasFactory<PayrollAdjustmentFactory> */
    use HasFactory;

    public const TYPES = [
        'bonus' => 'Bonus',
        'deduction' => 'Potongan',
    ];

    public const SCHEDULES = [
        'one_time' => 'Sekali',
        'recurring' => 'Recurring bulanan',
        'annual' => 'Tahunan',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
            'source_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new PayrollEmployeeScope);

        static::saving(function (PayrollAdjustment $adjustment): void {
            $adjustment->payout_period = $adjustment->schedule_type === 'annual'
                ? ($adjustment->payout_period
                    ?: CarbonImmutable::parse($adjustment->start_date)->format('Y-m'))
                : null;
        });
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }

    public function variable(): BelongsTo
    {
        return $this->belongsTo(PayrollVariable::class, 'payroll_variable_id');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(PayrollAdjustmentApplication::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
