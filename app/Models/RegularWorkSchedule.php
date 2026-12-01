<?php

namespace App\Models;

use Database\Factories\RegularWorkScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'company_id',
    'directorate_id',
    'department_id',
    'starts_on',
    'ends_on',
    'schedule_profile',
    'day_type',
    'shift',
    'check_in',
    'check_out',
    'check_out_day_offset',
    'standard_work_hours',
    'expected_punch_count',
    'overtime_starts_at',
    'overtime_ends_at',
    'notes',
])]
class RegularWorkSchedule extends Model
{
    /** @use HasFactory<RegularWorkScheduleFactory> */
    use HasFactory;

    public const PROFILES = SpecialWorkSchedule::PROFILES;

    public const DAY_TYPES = SpecialWorkSchedule::DAY_TYPES;

    public const SHIFTS = SpecialWorkSchedule::SHIFTS;

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'check_out_day_offset' => 'integer',
            'standard_work_hours' => 'decimal:1',
            'expected_punch_count' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function breaks(): HasMany
    {
        return $this->hasMany(RegularWorkScheduleBreak::class)->orderBy('sequence');
    }
}
