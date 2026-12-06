<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateFirstBreak('23:00:00');
    }

    public function down(): void
    {
        $this->updateFirstBreak('23:30:00');
    }

    private function updateFirstBreak(string $breakOut): void
    {
        $scheduleIds = DB::table('regular_work_schedules')
            ->where('name', 'Jadwal Reguler Yifang')
            ->whereNull('company_id')
            ->whereNull('directorate_id')
            ->whereNull('department_id')
            ->where('schedule_profile', 'general')
            ->where('day_type', 'sunday_thursday')
            ->where('shift', 'night')
            ->pluck('id');

        if ($scheduleIds->isEmpty()) {
            return;
        }

        DB::table('regular_work_schedule_breaks')
            ->whereIn('regular_work_schedule_id', $scheduleIds)
            ->where('sequence', 1)
            ->update([
                'break_out' => $breakOut,
                'updated_at' => now(),
            ]);
    }
};
