<?php

namespace App\Models;

use App\Support\PayrollEmployeeScope;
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
    'start_date',
    'end_date',
    'is_active',
    'notes',
    'created_by',
    'updated_by',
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
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new PayrollEmployeeScope);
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
