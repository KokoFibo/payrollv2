<?php

namespace App\Http\Requests;

class UpdatePeriodicSalaryRequest extends PeriodicSalaryAdjustmentRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'new_salary' => ['required', 'integer', 'min:0'],
        ];
    }
}
