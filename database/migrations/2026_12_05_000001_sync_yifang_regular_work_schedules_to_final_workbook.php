<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ScheduleName = 'Jadwal Reguler Yifang';

    public function up(): void
    {
        $now = now();

        foreach ($this->schedules() as $schedule) {
            $profile = $schedule['profile'];
            $dayType = $schedule['day_type'];
            $shift = $schedule['shift'];

            $scheduleModel = DB::table('regular_work_schedules')
                        ->where('name', self::ScheduleName)
                        ->where('company_id', null)
                        ->where('directorate_id', null)
                        ->where('department_id', null)
                        ->where('schedule_profile', $profile)
                        ->where('day_type', $dayType)
                        ->where('shift', $shift)
                        ->orderByDesc('id');
            $scheduleId = $scheduleModel->value('id');
            $values = [
                        'name' => self::ScheduleName,
                        'company_id' => null,
                        'directorate_id' => null,
                        'department_id' => null,
                        'starts_on' => '2020-01-01',
                        'ends_on' => null,
                        'schedule_profile' => $profile,
                        'day_type' => $dayType,
                        'shift' => $shift,
                        'check_in' => $schedule['check_in'],
                        'check_out' => $schedule['check_out'],
                        'check_out_day_offset' => $schedule['check_out_day_offset'],
                        'standard_work_hours' => $schedule['standard_work_hours'],
                        'expected_punch_count' => $schedule['expected_punch_count'],
                        'overtime_starts_at' => null,
                        'overtime_ends_at' => null,
                        'notes' => 'Diselaraskan dengan Jadwal Kerja Regular Yifang - Final + Jam Kerja Maks final.xlsx.',
                        'updated_at' => $now,
            ];

            if ($scheduleId === null) {
                $scheduleId = DB::table('regular_work_schedules')->insertGetId([
                    ...$values,
                    'created_at' => $now,
                ]);
            } else {
                DB::table('regular_work_schedules')
                    ->where('id', $scheduleId)
                    ->update($values);
            }

            DB::table('regular_work_schedule_breaks')
                ->where('regular_work_schedule_id', $scheduleId)
                ->delete();

            foreach ($schedule['breaks'] as $index => $rule) {
                if (! isset($rule['out'], $rule['in'])) {
                    continue;
                }

                DB::table('regular_work_schedule_breaks')->insert([
                    'regular_work_schedule_id' => $scheduleId,
                    'sequence' => $index + 1,
                    'break_out' => $rule['out'],
                    'break_in' => $rule['in'],
                    'break_out_day_offset' => 0,
                    'break_in_day_offset' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * @return list<array{
     *     profile: string,
     *     day_type: string,
     *     shift: string,
     *     check_in: string,
     *     check_out: string,
     *     check_out_day_offset: int,
     *     standard_work_hours: float,
     *     expected_punch_count: int,
     *     breaks: list<array{out: string, in: string}>
     * }>
     */
    private function schedules(): array
    {
        return [
            ['profile' => 'general', 'day_type' => 'sunday_thursday', 'shift' => 'day', 'check_in' => '08:00', 'check_out' => '17:00', 'check_out_day_offset' => 0, 'standard_work_hours' => 8.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '11:00', 'in' => '12:00'], ['out' => '11:30', 'in' => '12:30'], ['out' => '12:00', 'in' => '13:00']]],
            ['profile' => 'general', 'day_type' => 'sunday_thursday', 'shift' => 'night', 'check_in' => '20:00', 'check_out' => '05:00', 'check_out_day_offset' => 1, 'standard_work_hours' => 8.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '23:30', 'in' => '00:00'], ['out' => '23:30', 'in' => '00:30'], ['out' => '00:00', 'in' => '01:00']]],
            ['profile' => 'general', 'day_type' => 'friday', 'shift' => 'day', 'check_in' => '08:00', 'check_out' => '17:00', 'check_out_day_offset' => 0, 'standard_work_hours' => 7.5, 'expected_punch_count' => 4, 'breaks' => [['out' => '11:30', 'in' => '13:00']]],
            ['profile' => 'general', 'day_type' => 'friday', 'shift' => 'night', 'check_in' => '20:00', 'check_out' => '05:00', 'check_out_day_offset' => 1, 'standard_work_hours' => 8.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '23:00', 'in' => '00:00'], ['out' => '23:30', 'in' => '00:30'], ['out' => '00:00', 'in' => '01:00']]],
            ['profile' => 'general', 'day_type' => 'saturday', 'shift' => 'day', 'check_in' => '08:00', 'check_out' => '15:00', 'check_out_day_offset' => 0, 'standard_work_hours' => 6.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '11:00', 'in' => '12:00'], ['out' => '11:30', 'in' => '12:30'], ['out' => '12:00', 'in' => '13:00']]],
            ['profile' => 'general', 'day_type' => 'saturday', 'shift' => 'night', 'check_in' => '17:00', 'check_out' => '00:00', 'check_out_day_offset' => 1, 'standard_work_hours' => 6.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '20:30', 'in' => '21:30'], ['out' => '21:00', 'in' => '22:00']]],
            ['profile' => 'security', 'day_type' => 'sunday_thursday', 'shift' => 'day', 'check_in' => '08:00', 'check_out' => '20:00', 'check_out_day_offset' => 0, 'standard_work_hours' => 8.0, 'expected_punch_count' => 2, 'breaks' => []],
            ['profile' => 'security', 'day_type' => 'sunday_thursday', 'shift' => 'night', 'check_in' => '20:00', 'check_out' => '08:00', 'check_out_day_offset' => 1, 'standard_work_hours' => 8.0, 'expected_punch_count' => 2, 'breaks' => []],
            ['profile' => 'security', 'day_type' => 'friday', 'shift' => 'day', 'check_in' => '08:00', 'check_out' => '20:00', 'check_out_day_offset' => 0, 'standard_work_hours' => 8.0, 'expected_punch_count' => 2, 'breaks' => []],
            ['profile' => 'security', 'day_type' => 'friday', 'shift' => 'night', 'check_in' => '20:00', 'check_out' => '08:00', 'check_out_day_offset' => 1, 'standard_work_hours' => 8.0, 'expected_punch_count' => 2, 'breaks' => []],
            ['profile' => 'security', 'day_type' => 'saturday', 'shift' => 'day', 'check_in' => '08:00', 'check_out' => '17:00', 'check_out_day_offset' => 0, 'standard_work_hours' => 6.0, 'expected_punch_count' => 2, 'breaks' => []],
            ['profile' => 'security', 'day_type' => 'saturday', 'shift' => 'night', 'check_in' => '17:00', 'check_out' => '00:00', 'check_out_day_offset' => 1, 'standard_work_hours' => 6.0, 'expected_punch_count' => 2, 'breaks' => []],
            ['profile' => 'qc_aging', 'day_type' => 'sunday_thursday', 'shift' => 'day', 'check_in' => '08:00', 'check_out' => '17:00', 'check_out_day_offset' => 0, 'standard_work_hours' => 8.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '11:00', 'in' => '12:00'], ['out' => '12:00', 'in' => '13:00']]],
            ['profile' => 'qc_aging', 'day_type' => 'sunday_thursday', 'shift' => 'night', 'check_in' => '20:00', 'check_out' => '05:00', 'check_out_day_offset' => 1, 'standard_work_hours' => 8.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '23:00', 'in' => '00:00'], ['out' => '00:00', 'in' => '01:00']]],
            ['profile' => 'qc_aging', 'day_type' => 'friday', 'shift' => 'day', 'check_in' => '08:00', 'check_out' => '17:00', 'check_out_day_offset' => 0, 'standard_work_hours' => 7.5, 'expected_punch_count' => 4, 'breaks' => [['out' => '10:00', 'in' => '11:30'], ['out' => '11:30', 'in' => '13:00']]],
            ['profile' => 'qc_aging', 'day_type' => 'friday', 'shift' => 'night', 'check_in' => '20:00', 'check_out' => '05:00', 'check_out_day_offset' => 1, 'standard_work_hours' => 8.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '23:00', 'in' => '00:00'], ['out' => '00:00', 'in' => '01:00']]],
            ['profile' => 'qc_aging', 'day_type' => 'saturday', 'shift' => 'day', 'check_in' => '08:00', 'check_out' => '15:00', 'check_out_day_offset' => 0, 'standard_work_hours' => 6.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '11:00', 'in' => '12:00'], ['out' => '12:00', 'in' => '13:00']]],
            ['profile' => 'qc_aging', 'day_type' => 'saturday', 'shift' => 'night', 'check_in' => '20:00', 'check_out' => '03:00', 'check_out_day_offset' => 1, 'standard_work_hours' => 6.0, 'expected_punch_count' => 4, 'breaks' => [['out' => '23:00', 'in' => '00:00'], ['out' => '00:00', 'in' => '01:00']]],
        ];
    }

    public function down(): void
    {
        // The schedule update is a data correction and is intentionally not reverted.
    }
};
