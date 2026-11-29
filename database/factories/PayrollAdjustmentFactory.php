<?php

namespace Database\Factories;

use App\Models\Karyawan;
use App\Models\PayrollAdjustment;
use App\Models\PayrollVariable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollAdjustment>
 */
class PayrollAdjustmentFactory extends Factory
{
    public function definition(): array
    {
        $startDate = fake()->dateTimeBetween('-2 months', '+2 months');
        $type = fake()->randomElement(array_keys(PayrollAdjustment::TYPES));
        $name = fake()->unique()->words(2, true);

        return [
            'karyawan_id' => Karyawan::factory(),
            'payroll_variable_id' => PayrollVariable::factory()->state([
                'type' => $type,
                'name' => $name,
            ]),
            'type' => $type,
            'name' => $name,
            'amount' => fake()->numberBetween(25_000, 500_000),
            'schedule_type' => fake()->randomElement(array_keys(PayrollAdjustment::SCHEDULES)),
            'start_date' => $startDate->format('Y-m-d'),
            'end_date' => null,
            'is_active' => true,
            'notes' => null,
        ];
    }
}
