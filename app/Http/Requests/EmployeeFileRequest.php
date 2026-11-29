<?php

namespace App\Http\Requests;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeFileRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();
        $karyawan = $this->route('karyawan');

        return $karyawan instanceof Karyawan
            && ($user?->can('manageFiles', $karyawan) ?? false);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $isReplacement = $this->route('fileId') !== null;
        $extensions = implode(',', config('payroll.employee_document_upload.extensions', []));

        return [
            'type' => [
                Rule::requiredIf(! $isReplacement),
                'string',
                Rule::in(array_keys(config('payroll.employee_documents', []))),
            ],
            'file' => [
                'required',
                'file',
                "mimes:{$extensions}",
                'max:'.(int) config('payroll.employee_document_upload.max_size_kb', 10240),
            ],
        ];
    }
}
