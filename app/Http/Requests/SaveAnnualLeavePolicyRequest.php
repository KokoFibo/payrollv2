<?php

namespace App\Http\Requests;

use App\Models\AnnualLeavePolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveAnnualLeavePolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('access-developer-settings') ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $policy = $this->route('annualLeavePolicy');

        return [
            'year' => [
                'required',
                'integer',
                'between:2000,2100',
                Rule::unique('annual_leave_policies', 'year')
                    ->ignore($policy instanceof AnnualLeavePolicy ? $policy->id : null),
            ],
            'entitlement_days' => ['required', 'numeric', 'min:0', 'max:366'],
            'carry_over_max_days' => ['required', 'numeric', 'min:0', 'max:366'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
