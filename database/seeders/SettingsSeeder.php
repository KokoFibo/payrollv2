<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('payroll.settings', []) as $group => $settings) {
            foreach ($settings as $key => $configuration) {
                Setting::query()->updateOrCreate(
                    ['key' => $key],
                    [
                        'group' => $group,
                        'label' => $configuration['label'],
                        'value' => (string) $configuration['value'],
                        'type' => $configuration['type'] ?? 'string',
                    ],
                );
            }
        }

        foreach (config('frontend_tables.pages', []) as $page) {
            $value = collect($page['columns'] ?? [])
                ->map(fn (array $column, string $key): array => [
                    'key' => $key,
                    'visible' => (bool) ($column['required'] ?? false)
                        || (bool) ($column['visible'] ?? false),
                ])
                ->values()
                ->all();

            Setting::query()->updateOrCreate(
                ['key' => $page['setting_key']],
                [
                    'group' => 'tables',
                    'label' => $page['label'].' Extra Columns',
                    'value' => json_encode($value, JSON_THROW_ON_ERROR),
                    'type' => 'json',
                ],
            );
        }
    }
}
