<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveFrontendTableColumnsRequest extends FormRequest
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
        return [
            'pages' => ['required', 'array'],
            'pages.*.items' => ['required', 'array', 'min:1'],
            'pages.*.items.*.key' => ['required', 'string'],
            'pages.*.items.*.visible' => ['required', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $configuredPages = config('frontend_tables.pages', []);

                foreach (array_keys($configuredPages) as $page) {
                    $items = $this->input("pages.{$page}.items");

                    if (! is_array($items)) {
                        $validator->errors()->add(
                            "pages.{$page}.items",
                            'Daftar kolom halaman wajib dikirim.',
                        );

                        continue;
                    }

                    $allowed = array_keys($configuredPages[$page]['columns'] ?? []);
                    $submitted = collect($items)->pluck('key')->all();

                    if (count($submitted) !== count(array_unique($submitted))) {
                        $validator->errors()->add(
                            "pages.{$page}.items",
                            'Terdapat kolom duplikat pada halaman ini.',
                        );
                    }

                    if (array_diff($submitted, $allowed) !== []) {
                        $validator->errors()->add(
                            "pages.{$page}.items",
                            'Terdapat kolom yang tidak terdaftar pada halaman ini.',
                        );
                    }

                    if (array_diff($allowed, $submitted) !== []) {
                        $validator->errors()->add(
                            "pages.{$page}.items",
                            'Seluruh kolom tambahan harus dikirim untuk menyimpan urutan.',
                        );
                    }
                }
            },
        ];
    }
}
