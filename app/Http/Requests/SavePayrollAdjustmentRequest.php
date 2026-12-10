<?php

namespace App\Http\Requests;

use App\Models\PayrollAdjustment;
use App\Models\PayrollVariable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SavePayrollAdjustmentRequest extends FormRequest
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
        if ($this->has('items')) {
            return [
                'karyawan_id' => ['required', 'integer', 'exists:karyawans,id'],
                'items' => ['required', 'array', 'min:1', 'max:50'],
                'items.*.payroll_variable_id' => ['required', 'integer', 'exists:payroll_variables,id'],
                'items.*.type' => ['required', Rule::in(array_keys(PayrollAdjustment::TYPES))],
                'items.*.amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
                'items.*.schedule_type' => ['required', Rule::in(array_keys(PayrollAdjustment::SCHEDULES))],
                'items.*.start_date' => ['required', 'date'],
                'items.*.end_date' => ['nullable', 'date'],
                'items.*.is_active' => ['sometimes', 'boolean'],
                'items.*.notes' => ['nullable', 'string', 'max:1000'],
            ];
        }

        return [
            'karyawan_id' => ['required', 'integer', 'exists:karyawans,id'],
            'payroll_variable_id' => [
                'required',
                'integer',
                Rule::exists('payroll_variables', 'id')
                    ->where(fn ($query) => $query->where('type', $this->input('type'))),
            ],
            'type' => ['required', Rule::in(array_keys(PayrollAdjustment::TYPES))],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'schedule_type' => ['required', Rule::in(array_keys(PayrollAdjustment::SCHEDULES))],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (is_array($items)) {
            $normalizedItems = [];

            foreach ($items as $item) {
                if (! is_array($item)) {
                    $normalizedItems[] = $item;

                    continue;
                }

                if (in_array($item['schedule_type'] ?? null, ['one_time', 'annual'], true) && empty($item['end_date'])) {
                    $item['end_date'] = $item['start_date'] ?? null;
                }

                $item['is_active'] = array_key_exists('is_active', $item)
                    ? (bool) $item['is_active']
                    : true;
                $normalizedItems[] = $item;
            }

            $this->merge([
                'items' => $normalizedItems,
            ]);

            return;
        }

        $this->merge([
            'is_active' => $this->has('is_active')
                ? $this->boolean('is_active')
                : true,
        ]);

        if (in_array($this->input('schedule_type'), ['one_time', 'annual'], true) && ! $this->filled('end_date')) {
            $this->merge(['end_date' => $this->input('start_date')]);
        }
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $items = $this->input('items');
                $checks = is_array($items)
                    ? $items
                    : [[
                        'payroll_variable_id' => $this->input('payroll_variable_id'),
                        'type' => $this->input('type'),
                    ]];
                $variables = PayrollVariable::query()
                    ->whereIn(
                        'id',
                        collect($checks)->pluck('payroll_variable_id')->filter()->all(),
                    )
                    ->pluck('type', 'id');

                foreach ($checks as $index => $item) {
                    if (! is_array($item)) {
                        continue;
                    }

                    $variableId = $item['payroll_variable_id'] ?? null;
                    $type = $item['type'] ?? null;

                    if ($variableId && $type && $variables->get($variableId) !== $type) {
                        $key = is_array($items)
                            ? "items.{$index}.payroll_variable_id"
                            : 'payroll_variable_id';
                        $validator->errors()->add(
                            $key,
                            'Nama variable tidak sesuai dengan jenis yang dipilih.',
                        );
                    }
                }

                if (is_array($items)) {
                    foreach ($items as $index => $item) {
                        if (! is_array($item)) {
                            continue;
                        }

                        if (
                            ! empty($item['end_date'])
                            && ! empty($item['start_date'])
                            && strtotime((string) $item['end_date']) < strtotime((string) $item['start_date'])
                        ) {
                            $validator->errors()->add(
                                "items.{$index}.end_date",
                                'Tanggal akhir harus sama atau setelah tanggal mulai.',
                            );
                        }
                    }
                }
            },
        ];
    }
}
