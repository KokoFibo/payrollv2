<?php

namespace Database\Factories;

use App\Models\PayrollAdjustment;
use App\Models\PayrollVariable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PayrollVariable>
 */
class PayrollVariableFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => fake()->randomElement(array_keys(PayrollAdjustment::TYPES)),
            'name' => fake()->unique()->words(2, true),
        ];
    }
}
