<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'regular_work_schedule_id',
    'sequence',
    'break_out',
    'break_in',
    'break_out_day_offset',
    'break_in_day_offset',
])]
class RegularWorkScheduleBreak extends Model
{
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'break_out_day_offset' => 'integer',
            'break_in_day_offset' => 'integer',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(RegularWorkSchedule::class, 'regular_work_schedule_id');
    }
}
