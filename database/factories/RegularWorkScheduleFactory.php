<?php

namespace Database\Factories;

use App\Models\RegularWorkSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RegularWorkSchedule>
 */
class RegularWorkScheduleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Jadwal Reguler',
            'company_id' => null,
            'directorate_id' => null,
            'department_id' => null,
            'starts_on' => '2026-01-01',
            'ends_on' => null,
            'schedule_profile' => 'general',
            'day_type' => 'sunday_thursday',
            'shift' => 'day',
            'check_in' => '08:00:00',
            'check_out' => '17:00:00',
            'check_out_day_offset' => 0,
            'standard_work_hours' => 8,
            'expected_punch_count' => 4,
            'overtime_starts_at' => null,
            'overtime_ends_at' => null,
            'notes' => null,
        ];
    }
}
