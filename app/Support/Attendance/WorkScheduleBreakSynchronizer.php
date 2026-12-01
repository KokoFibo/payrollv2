<?php

namespace App\Support\Attendance;

use App\Models\RegularWorkSchedule;
use App\Models\SpecialWorkSchedule;

class WorkScheduleBreakSynchronizer
{
    /**
     * @param  list<array{break_out: string, break_in: string, break_out_day_offset?: int, break_in_day_offset?: int}>  $breaks
     */
    public function sync(
        RegularWorkSchedule|SpecialWorkSchedule $schedule,
        array $breaks,
    ): void {
        $schedule->breaks()->delete();

        foreach (array_values($breaks) as $index => $break) {
            $schedule->breaks()->create([
                'sequence' => $index + 1,
                'break_out' => $break['break_out'],
                'break_in' => $break['break_in'],
                'break_out_day_offset' => (int) ($break['break_out_day_offset'] ?? 0),
                'break_in_day_offset' => (int) ($break['break_in_day_offset'] ?? 0),
            ]);
        }

        $schedule->unsetRelation('breaks');
    }
}
