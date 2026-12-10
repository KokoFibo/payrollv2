<?php

use App\Enums\KaryawanStatus;
use App\Models\Karyawan;
use App\Models\User;
use Database\Seeders\SettingsSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('admin can update application settings', function () {
    $admin = User::factory()->create(['role' => 5]);
    $this->seed(SettingsSeeder::class);

    $this->actingAs($admin)
        ->put('/admin/settings', [
            'general' => [
                'company_name' => 'PT Modern Payroll',
            ],
            'payroll' => [
                'jp_salary_cap' => 11_086_300,
                'jkk_company_rate' => 0.89,
            ],
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('settings', [
        'key' => 'company_name',
        'value' => 'PT Modern Payroll',
    ])->assertDatabaseHas('settings', [
        'key' => 'jp_salary_cap',
        'value' => '11086300',
    ])->assertDatabaseHas('settings', [
        'key' => 'jkk_company_rate',
        'value' => '0.89',
    ]);
});

test('settings page only exposes settings used by the system', function () {
    $admin = User::factory()->create(['role' => 5]);
    $this->seed(SettingsSeeder::class);

    $this->actingAs($admin)
        ->get('/admin/settings')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('settings.general', 1)
            ->where('settings.general.0.key', 'company_name')
            ->has('settings.payroll', 2)
            ->where('settings.payroll.0.key', 'jp_salary_cap')
            ->where('settings.payroll.1.key', 'jkk_company_rate')
            ->missing('settings.attendance'));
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
