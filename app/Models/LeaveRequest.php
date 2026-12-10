<?php

namespace App\Models;

use App\Support\PayrollEmployeeScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'karyawan_id',
    'type',
    'starts_on',
    'ends_on',
    'total_days',
    'reason',
    'notes',
    'attachment_path',
    'attachment_name',
    'created_by',
    'updated_by',
    'use_annual_leave',
    'annual_leave_days',
    'unpaid_absence_days',
    'payroll_status',
    'balance_year',
])]
class LeaveRequest extends Model
{
    public const TYPES = [
        'leave' => 'Cuti',
        'sick' => 'Sakit',
        'permission' => 'Izin',
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'total_days' => 'integer',
            'use_annual_leave' => 'boolean',
            'annual_leave_days' => 'decimal:1',
            'unpaid_absence_days' => 'decimal:1',
            'balance_year' => 'integer',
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

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    public function leaveUsages(): HasMany
    {
        return $this->hasMany(LeaveRequestLeaveUsage::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
