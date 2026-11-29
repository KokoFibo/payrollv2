<?php

namespace App\Http\Requests;

use App\Models\PayrollAdjustment;
use App\Models\PayrollVariable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePayrollVariableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-payroll') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $variable = $this->route('payrollVariable');
        $variableId = $variable instanceof PayrollVariable ? $variable->id : null;

        return [
            'type' => ['required', Rule::in(array_keys(PayrollAdjustment::TYPES))],
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('payroll_variables', 'name')
                    ->where(fn ($query) => $query->where('type', $this->input('type')))
                    ->ignore($variableId),
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => trim((string) $this->input('name'))]);
    }
}
