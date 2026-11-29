<?php

use App\Enums\KaryawanStatus;
use App\Models\EmployeeFile;
use App\Models\Karyawan;
use App\Models\PayrollAdjustment;
use App\Models\PayrollAuditLog;
use App\Models\PayrollVariable;
use App\Models\User;
use App\Support\Payroll\MutationLock;
use Inertia\Testing\AssertableInertia as Assert;

function authorizationTestEmployee(array $overrides = []): Karyawan
{
    return Karyawan::factory()->create([
        'status_karyawan' => KaryawanStatus::Pkwt->value,
        'gaji_pokok' => 5_000_000,
        ...$overrides,
    ]);
}

test('admin can update toggle and delete bonus without approval', function () {
    $admin = User::factory()->create(['role' => 5]);
    $employee = authorizationTestEmployee();
    $adjustment = PayrollAdjustment::factory()->create([
        'karyawan_id' => $employee->id,
        'amount' => 100_000,
    ]);
    $payload = [
        'karyawan_id' => $employee->id,
        'payroll_variable_id' => $adjustment->payroll_variable_id,
        'type' => $adjustment->type,
        'amount' => 250_000,
        'schedule_type' => $adjustment->schedule_type,
        'start_date' => $adjustment->start_date->toDateString(),
        'end_date' => $adjustment->end_date?->toDateString(),
        'is_active' => true,
    ];

    $this->actingAs($admin)
        ->put(route('admin.payroll-adjustments.update', $adjustment), $payload)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($adjustment->refresh()->amount)->toBe(250_000);

    $this->actingAs($admin)
        ->patch(route('admin.payroll-adjustments.toggle', $adjustment))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($adjustment->refresh()->is_active)->toBeFalse();

    $this->actingAs($admin)
        ->delete(route('admin.payroll-adjustments.destroy', $adjustment))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($adjustment->fresh())->toBeNull();
});

test('admin can update and delete unused bonus variable names without approval', function () {
    $admin = User::factory()->create(['role' => 5]);
    $variable = PayrollVariable::factory()->create([
        'type' => 'bonus',
        'name' => 'Bonus Lama',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.payroll-variables.update', $variable), [
            'type' => 'bonus',
            'name' => 'Bonus Baru',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($variable->refresh()->name)->toBe('Bonus Baru');

    $this->actingAs($admin)
        ->delete(route('admin.payroll-variables.destroy', $variable))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($variable->fresh())->toBeNull();
});

test('admin cannot delete employees or mutate employee documents', function () {
    $admin = User::factory()->create(['role' => 5]);
    $employee = authorizationTestEmployee(['id_file_karyawan' => 'AUTHADMIN1']);
    $path = 'employees/factory/AUTHADMIN1/ktp.webp';
    $file = EmployeeFile::query()->create([
        'karyawan_id' => $employee->id,
        'type' => 'ktp',
        'original_name' => 'ktp.webp',
        'path' => $path,
        'mime_type' => 'image/webp',
        'file_size' => 7,
        'source' => 'applicant',
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.employees.destroy', $employee))
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.employees.files.store', $employee), ['type' => 'kk'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->post(route('admin.employees.files.update', [$employee, $file->id]), ['_method' => 'put'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->delete(route('admin.employees.files.destroy', [$employee, $file->id]))
        ->assertForbidden();

    expect($employee->fresh())->not->toBeNull()
        ->and($file->fresh())->not->toBeNull();
});

test('senior admin can delete employee without approval', function () {
    $senior = User::factory()->create(['role' => 6]);
    $employee = authorizationTestEmployee();

    $this->actingAs($senior)
        ->delete(route('admin.employees.destroy', $employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($employee->fresh())->toBeNull();
});

test('global mutation lock blocks all non developers and developer bypasses it', function () {
    $admin = User::factory()->create(['role' => 5]);
    $senior = User::factory()->create(['role' => 6]);
    $super = User::factory()->create(['role' => 7]);
    $developer = User::factory()->create(['role' => 8]);
    app(MutationLock::class)->update(true);

    foreach ([$admin, $senior, $super] as $user) {
        $this->actingAs($user)
            ->from(route('admin.employees.index'))
            ->post(route('admin.employees.store'), [])
            ->assertRedirect(route('admin.employees.index'))
            ->assertSessionHasErrors('mutation_lock');
    }

    $this->actingAs($developer)
        ->post(route('admin.payroll-variables.store'), [
            'type' => 'deduction',
            'name' => 'Developer Variable',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(PayrollVariable::query()->where('name', 'Developer Variable')->exists())->toBeTrue();

    $this->actingAs($super)
        ->put(route('admin.super-admin-dashboard.mutation-lock.update'), ['locked' => false])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(app(MutationLock::class)->locked())->toBeFalse();
});

test('audit center filters salary and adjustment logs down to minute precision', function () {
    $senior = User::factory()->create(['role' => 6]);
    $employee = authorizationTestEmployee();

    PayrollAuditLog::query()->create([
        'actor_name' => 'Admin',
        'actor_role' => 5,
        'event_type' => 'employee_updated',
        'subject_type' => 'karyawan',
        'subject_id' => $employee->id,
        'subject_label' => 'Gaji diubah',
        'karyawan_id' => $employee->id,
        'employee_nip' => $employee->nip,
        'employee_name' => $employee->nama,
        'changes' => [],
        'metadata' => [],
        'occurred_at' => '2026-11-29 10:15:00',
    ]);
    PayrollAuditLog::query()->create([
        'actor_name' => 'Admin',
        'actor_role' => 5,
        'event_type' => 'payroll_adjustment_updated',
        'subject_type' => 'payroll_adjustment',
        'subject_id' => 10,
        'subject_label' => 'Seragam diubah',
        'karyawan_id' => $employee->id,
        'employee_nip' => $employee->nip,
        'employee_name' => $employee->nama,
        'changes' => [],
        'metadata' => [],
        'occurred_at' => '2026-11-29 10:16:00',
    ]);

    $this->actingAs($senior)
        ->get(route('admin.senior-admin-dashboard.index', [
            'audit_category' => 'adjustment',
            'audit_from' => '2026-11-29T10:15',
            'audit_to' => '2026-11-29T10:16',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('SeniorAdmin/Dashboard')
            ->where('auditLogs.total', 1)
            ->where('auditLogs.data.0.event_type', 'payroll_adjustment_updated'));
});

test('super admin and senior admin pages are exclusive except for developer', function () {
    $senior = User::factory()->create(['role' => 6]);
    $super = User::factory()->create(['role' => 7]);
    $developer = User::factory()->create(['role' => 8]);

    $this->actingAs($senior)->get(route('admin.senior-admin-dashboard.index'))->assertOk();
    $this->actingAs($senior)->get(route('admin.super-admin-dashboard.index'))->assertForbidden();

    $this->actingAs($super)->get(route('admin.super-admin-dashboard.index'))->assertOk();
    $this->actingAs($super)->get(route('admin.senior-admin-dashboard.index'))->assertForbidden();

    $this->actingAs($developer)->get(route('admin.super-admin-dashboard.index'))->assertOk();
    $this->actingAs($developer)->get(route('admin.senior-admin-dashboard.index'))->assertOk();
});
