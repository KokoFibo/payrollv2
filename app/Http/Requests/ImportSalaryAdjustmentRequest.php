<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImportSalaryAdjustmentRequest extends FormRequest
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
            'period_month' => ['required', 'date_format:Y-m'],
            'file' => ['required', 'file', 'extensions:xlsx', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'period_month.required' => 'Periode efektif wajib dipilih.',
            'period_month.date_format' => 'Format periode efektif tidak valid.',
            'file.required' => 'File Excel wajib dipilih.',
            'file.extensions' => 'File harus menggunakan ekstensi .xlsx.',
            'file.max' => 'Ukuran file maksimal 10 MB.',
        ];
    }
}
