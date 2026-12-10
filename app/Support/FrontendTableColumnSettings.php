<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Collection;

class FrontendTableColumnSettings
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function pages(): array
    {
        return collect(config('frontend_tables.pages', []))
            ->map(fn (array $page, string $key): array => [
                'key' => $key,
                'label' => $page['label'],
                'description' => $page['description'],
                'columns' => $this->orderedColumns($key),
                'default_columns' => $this->defaultColumns($key),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function orderedColumns(string $page): array
    {
        $definitions = $this->definitions($page);
        $stored = $this->storedItems($page);
        $ordered = [];

        $hasCompleteStoredOrder = collect($stored)->pluck('key')->sort()->values()->all()
            === collect(array_keys($definitions))->sort()->values()->all();

        if ($hasCompleteStoredOrder) {
            foreach ($stored as $item) {
                $key = (string) ($item['key'] ?? '');

                if (! isset($definitions[$key]) || isset($ordered[$key])) {
                    continue;
                }

                $ordered[$key] = [
                    'key' => $key,
                    ...$definitions[$key],
                    'visible' => (bool) ($item['visible'] ?? false),
                ];
            }
        }

        foreach ($definitions as $key => $definition) {
            if (! isset($ordered[$key])) {
                $required = (bool) ($definition['required'] ?? false);
                $ordered[$key] = [
                    'key' => $key,
                    ...$definition,
                    'visible' => $required || (bool) ($definition['visible'] ?? false),
                ];
            }
        }

        $columns = collect($ordered)
            ->map(fn (array $column): array => [
                ...$column,
                'visible' => (bool) ($column['required'] ?? false) || $column['visible'],
            ])
            ->values();
        $left = $columns->filter(fn (array $column): bool => ($column['sticky'] ?? null) === 'left');
        $right = $columns->filter(fn (array $column): bool => ($column['sticky'] ?? null) === 'right');
        $middle = $columns->reject(fn (array $column): bool => isset($column['sticky']));

        return $left->concat($middle)->concat($right)->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function visibleColumns(string $page): array
    {
        return array_values(array_filter(
            $this->orderedColumns($page),
            fn (array $column): bool => $column['visible'],
        ));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function extraValues(array $row, string $page): array
    {
        return collect($this->visibleColumns($page))
            ->mapWithKeys(fn (array $column): array => [
                $column['key'] => data_get($row, $column['value'] ?? $column['key']),
            ])
            ->all();
    }

    /**
     * @param  list<array{key: string, visible: bool}>  $items
     */
    public function savePage(string $page, array $items): void
    {
        $pageConfig = config("frontend_tables.pages.{$page}");
        $allowed = array_keys($pageConfig['columns'] ?? []);
        $normalized = Collection::make($items)
            ->filter(fn (array $item): bool => in_array($item['key'] ?? null, $allowed, true))
            ->unique('key')
            ->map(fn (array $item): array => [
                'key' => $item['key'],
                'visible' => (bool) ($pageConfig['columns'][$item['key']]['required'] ?? false)
                    || (bool) $item['visible'],
            ])
            ->values()
            ->all();

        foreach ($allowed as $key) {
            if (! collect($normalized)->contains('key', $key)) {
                $normalized[] = ['key' => $key, 'visible' => false];
            }
        }

        $normalizedColumns = collect($normalized)
            ->map(fn (array $item): array => [
                ...$item,
                'visible' => (bool) ($pageConfig['columns'][$item['key']]['required'] ?? false)
                    || (bool) $item['visible'],
                'sticky' => $pageConfig['columns'][$item['key']]['sticky'] ?? null,
            ])
            ->values();
        $normalized = $normalizedColumns
            ->filter(fn (array $item): bool => $item['sticky'] === 'left')
            ->concat($normalizedColumns->reject(fn (array $item): bool => isset($item['sticky'])))
            ->concat($normalizedColumns->filter(fn (array $item): bool => $item['sticky'] === 'right'))
            ->map(fn (array $item): array => [
                'key' => $item['key'],
                'visible' => $item['visible'],
            ])
            ->values()
            ->all();

        Setting::query()->updateOrCreate(
            ['key' => $pageConfig['setting_key']],
            [
                'group' => 'tables',
                'label' => $pageConfig['label'].' Extra Columns',
                'value' => json_encode($normalized, JSON_THROW_ON_ERROR),
                'type' => 'json',
            ],
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function definitions(string $page): array
    {
        return config("frontend_tables.pages.{$page}.columns", []);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function defaultColumns(string $page): array
    {
        $columns = collect($this->definitions($page))
            ->map(fn (array $column, string $key): array => [
                'key' => $key,
                ...$column,
                'visible' => (bool) ($column['required'] ?? false)
                    || (bool) ($column['visible'] ?? false),
            ])
            ->values();
        $left = $columns->filter(fn (array $column): bool => ($column['sticky'] ?? null) === 'left');
        $right = $columns->filter(fn (array $column): bool => ($column['sticky'] ?? null) === 'right');
        $middle = $columns->reject(fn (array $column): bool => isset($column['sticky']));

        return $left->concat($middle)->concat($right)->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function storedItems(string $page): array
    {
        $settingKey = config("frontend_tables.pages.{$page}.setting_key");

        if (! is_string($settingKey) || $settingKey === '') {
            return [];
        }

        $value = Setting::query()->where('key', $settingKey)->value('value');

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }
}
