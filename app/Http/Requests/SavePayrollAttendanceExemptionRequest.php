<?php

namespace App\Http\Requests;

use App\Enums\KaryawanStatus;
use App\Enums\PayrollMethod;
use App\Models\Karyawan;
use App\Models\PayrollAttendanceExemption;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SavePayrollAttendanceExemptionRequest extends FormRequest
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
        return [
            'karyawan_id' => ['required', 'integer', 'exists:karyawans,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_active' => $this->has('is_active')
                ? $this->boolean('is_active')
                : true,
        ]);
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $employee = Karyawan::query()->find($this->integer('karyawan_id'));

                if ($employee === null) {
                    return;
                }

                if ($employee->metode_penggajian !== PayrollMethod::Monthly) {
                    $validator->errors()->add(
                        'karyawan_id',
                        'Exemption hanya berlaku untuk karyawan dengan penggajian bulanan.',
                    );
                }

                if (! in_array(
                    $employee->status_karyawan?->value,
                    KaryawanStatus::valuesForFilter('active'),
                    true,
                )) {
                    $validator->errors()->add(
                        'karyawan_id',
                        'Exemption hanya dapat dibuat untuk karyawan aktif.',
                    );
                }

                if (! $this->boolean('is_active')) {
                    return;
                }

                $routeExemption = $this->route('payrollAttendanceExemption');
                $overlap = PayrollAttendanceExemption::query()
                    ->where('karyawan_id', $employee->id)
                    ->overlapping(
                        (string) $this->input('starts_on'),
                        $this->filled('ends_on') ? (string) $this->input('ends_on') : null,
                    )
                    ->when(
                        $routeExemption instanceof PayrollAttendanceExemption,
                        fn ($query) => $query->where('id', '!=', $routeExemption->id),
                    )
                    ->exists();

                if ($overlap) {
                    $validator->errors()->add(
                        'starts_on',
                        'Rentang exemption bertabrakan dengan periode aktif lain untuk karyawan ini.',
                    );
                }
            },
        ];
    }
}
