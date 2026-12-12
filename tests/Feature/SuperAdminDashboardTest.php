<?php

use App\Enums\KaryawanStatus;
use App\Models\AdminVisibilitySetting;
use App\Models\Karyawan;
use App\Models\PayrollAuditLog;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('super admin dashboard is available to privileged roles', function (int $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)
        ->get('/admin/super-admin-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('SuperAdmin/Dashboard')
            ->has('readiness.eligibleEmployees')
            ->has('readiness.missingDirectorate')
            ->where('attendanceManualHoursEnabled', false));
})->with([
    'super admin' => [7],
    'developer' => [8],
]);

test('super admin dashboard rejects ordinary admins', function () {
    $admin = User::factory()->create(['role' => 5]);

    $this->actingAs($admin)
        ->get('/admin/super-admin-dashboard')
        ->assertForbidden();
});

test('super admin and developer can enable attendance manual hours', function (int $role) {
    $user = User::factory()->create(['role' => $role]);
    AdminVisibilitySetting::factory()->create(['id' => 1]);

    $this->actingAs($user)
        ->put(route('admin.super-admin-dashboard.attendance-manual-hours.update'), [
            'attendance_manual_hours_enabled' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(AdminVisibilitySetting::query()->value('attendance_manual_hours_enabled'))->toBeTrue();
})->with([
    'super admin' => [7],
    'developer' => [8],
]);

test('super admin setting changes create a payroll audit log', function () {
    $superAdmin = User::factory()->create(['role' => 7]);
    AdminVisibilitySetting::factory()->create(['id' => 1]);

    $this->actingAs($superAdmin)
        ->put(route('admin.super-admin-dashboard.attendance-manual-hours.update'), [
            'attendance_manual_hours_enabled' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $auditLog = PayrollAuditLog::query()->firstOrFail();
    expect($auditLog)
        ->event_type->toBe('payroll_setting_updated')
        ->subject_type->toBe('admin_visibility_setting');
    expect(collect($auditLog->changes)->first())->toMatchArray([
        'field' => 'attendance_manual_hours_enabled',
        'label' => 'Input jam attendance manual',
        'old' => false,
        'new' => true,
    ]);
});

test('developer setting changes do not create payroll audit logs', function () {
    $developer = User::factory()->create(['role' => 8]);
    AdminVisibilitySetting::factory()->create(['id' => 1]);

    $this->actingAs($developer)
        ->put(route('admin.super-admin-dashboard.attendance-manual-hours.update'), [
            'attendance_manual_hours_enabled' => true,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(PayrollAuditLog::query()->count())->toBe(0);
});

test('super admin dashboard exposes the attendance manual hours setting', function () {
    $developer = User::factory()->create(['role' => 8]);
    AdminVisibilitySetting::factory()->create([
        'id' => 1,
        'attendance_manual_hours_enabled' => true,
    ]);

    $this->actingAs($developer)
        ->get('/admin/super-admin-dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('attendanceManualHoursEnabled', true));
});

test('ordinary admins cannot enable attendance manual hours', function () {
    $admin = User::factory()->create(['role' => 5]);
    AdminVisibilitySetting::factory()->create([
        'id' => 1,
        'attendance_manual_hours_enabled' => false,
    ]);

    $this->actingAs($admin)
        ->put(route('admin.super-admin-dashboard.attendance-manual-hours.update'), [
            'attendance_manual_hours_enabled' => true,
        ])
        ->assertForbidden();

    expect(AdminVisibilitySetting::query()->value('attendance_manual_hours_enabled'))->toBeFalse();
});

test('super admin can download salary adjustment templates', function (string $routeName) {
    $superAdmin = User::factory()->create(['role' => 7]);
    Karyawan::factory()->create([
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);

    $response = $this->actingAs($superAdmin)->get(route($routeName));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toBe('application/zip');
})->with([
    'department' => ['admin.super-admin-dashboard.export-department'],
    'directorate' => ['admin.super-admin-dashboard.export-directorate'],
]);
