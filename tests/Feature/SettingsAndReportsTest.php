<?php

use App\Enums\KaryawanStatus;
use App\Models\Karyawan;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('admin can save ordered visible table columns', function () {
    $admin = User::factory()->create(['role' => 5]);
    $this->seed(SettingsSeeder::class);
    $payload = tableColumnPayload();
    $employeeItems = $payload['pages']['employees']['items'];
    $emailIndex = collect($employeeItems)->search(fn (array $item): bool => $item['key'] === 'email');
    $email = $employeeItems[$emailIndex];
    unset($employeeItems[$emailIndex]);
    $email['visible'] = true;
    $employeeItems[] = $email;
    $payload['pages']['employees']['items'] = array_values($employeeItems);

    $this->actingAs($admin)
        ->put('/admin/settings', $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $saved = json_decode(
        Setting::query()->where('key', 'employees_extra_columns')->value('value'),
        true,
    );

    expect($saved)->toHaveCount(count(config('frontend_tables.pages.employees.columns')))
        ->and($saved[count($saved) - 2]['key'])->toBe('email')
        ->and($saved[count($saved) - 2]['visible'])->toBeTrue()
        ->and($saved[count($saved) - 1]['key'])->toBe('actions');
});

test('settings page exposes table column configuration for all frontend tables', function () {
    $admin = User::factory()->create(['role' => 5]);
    $this->seed(SettingsSeeder::class);

    $this->actingAs($admin)
        ->get('/admin/settings')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('tablePages.employees.columns')
            ->has('tablePages.attendance.columns')
            ->has('tablePages.payroll.columns')
            ->where('tablePages.employees.key', 'employees')
            ->where('tablePages.attendance.key', 'attendance')
            ->where('tablePages.payroll.key', 'payroll'));
});

test('table column settings reject unknown database column keys', function () {
    $admin = User::factory()->create(['role' => 5]);
    $this->seed(SettingsSeeder::class);
    $payload = tableColumnPayload();
    $payload['pages']['employees']['items'][0]['key'] = 'password';

    $this->actingAs($admin)
        ->put('/admin/settings', $payload)
        ->assertSessionHasErrors('pages.employees.items');
});

test('reports render analytics for admins', function () {
    $admin = User::factory()->create(['role' => 6]);
    Karyawan::factory()->create([
        'status_karyawan' => KaryawanStatus::Pkwt->value,
        'gaji_pokok' => 4_500_000,
    ]);

    $this->actingAs($admin)
        ->get('/admin/reports')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Reports/Index')
            ->has('summary')
            ->where('summary.headcount', 1)
            ->where('summary.activeHeadcount', 1)
            ->has('statusBreakdown', 1)
            ->has('departmentBreakdown', 1));
});

test('reports are forbidden for admin role', function () {
    $admin = User::factory()->create(['role' => 5]);

    $this->actingAs($admin)->get('/admin/reports')->assertForbidden();
});

/**
 * @return array{pages: array<string, array{items: list<array{key: string, visible: bool}>}>}
 */
function tableColumnPayload(): array
{
    $pages = [];

    foreach (config('frontend_tables.pages', []) as $page => $configuration) {
        $pages[$page] = [
            'items' => collect(array_keys($configuration['columns']))
                ->map(fn (string $key): array => ['key' => $key, 'visible' => false])
                ->values()
                ->all(),
        ];
    }

    return ['pages' => $pages];
}
