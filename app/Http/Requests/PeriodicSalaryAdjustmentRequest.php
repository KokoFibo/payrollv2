<?php

namespace App\Http\Requests;

use App\Support\Payroll\PeriodicSalaryAdjustmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PeriodicSalaryAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-salary-adjustments') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'periodic_tenure' => [
                'required',
                'integer',
                Rule::in(array_keys(PeriodicSalaryAdjustmentService::TENURE_INCREMENTS)),
            ],
            'periodic_search' => ['nullable', 'string', 'max:100'],
            'periodic_company' => ['nullable', 'integer', 'exists:companies,id'],
            'periodic_directorate' => ['nullable', 'integer', 'exists:directorates,id'],
            'periodic_department' => ['nullable', 'integer', 'exists:departments,id'],
            'periodic_jabatan' => ['nullable', 'integer', 'exists:jabatans,id'],
        ];
    }
}
