<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'Jadwal Reguler Yifang';

        if (DB::table('regular_work_schedules')->where('name', $name)->exists()) {
            return;
        }

        $rows = [
            'Minggu - Kamis' => 'sunday_thursday',
            'Jumat' => 'friday',
            'Sabtu' => 'saturday',
        ];

        foreach ((array) config('attendance.profiles', []) as $profile => $profileConfig) {
            foreach ($rows as $dayType) {
                foreach ((array) data_get($profileConfig, "days.{$dayType}", []) as $shift => $shiftConfig) {
                    if (! is_array($shiftConfig)) {
                        continue;
                    }

                    $scheduleId = DB::table('regular_work_schedules')->insertGetId([
                        'name' => $name,
                        'company_id' => null,
                        'directorate_id' => null,
                        'department_id' => null,
                        'starts_on' => '2020-01-01',
                        'ends_on' => null,
                        'schedule_profile' => $profile,
                        'day_type' => $dayType,
                        'shift' => $shift,
                        'check_in' => $shiftConfig['check_in'],
                        'check_out' => $shiftConfig['check_out'],
                        'check_out_day_offset' => (int) ($shiftConfig['check_out_day_offset'] ?? 0),
                        'standard_work_hours' => (float) ($shiftConfig['standard_hours'] ?? 8),
                        'expected_punch_count' => (int) ($profileConfig['expected_punch_count'] ?? 4),
                        'overtime_starts_at' => null,
                        'overtime_ends_at' => null,
                        'notes' => 'Konfigurasi awal dari jadwal reguler aplikasi.',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    foreach ((array) ($shiftConfig['break_rules'] ?? []) as $index => $rule) {
                        if (! is_array($rule) || ! isset($rule['out'], $rule['in'])) {
                            continue;
                        }

                        DB::table('regular_work_schedule_breaks')->insert([
                            'regular_work_schedule_id' => $scheduleId,
                            'sequence' => $index + 1,
                            'break_out' => $rule['out'],
                            'break_in' => $rule['in'],
                            'break_out_day_offset' => 0,
                            'break_in_day_offset' => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        DB::table('regular_work_schedules')
            ->where('name', 'Jadwal Reguler Yifang')
            ->delete();
    }
};
