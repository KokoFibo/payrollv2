<?php

use App\Enums\KaryawanStatus;
use App\Enums\PayrollMethod;
use App\Models\Company;
use App\Models\Department;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\SalaryAdjustmentHistory;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function periodicAdjustmentEmployee(array $overrides = []): Karyawan
{
    return Karyawan::factory()->create([
        'status_karyawan' => KaryawanStatus::Pkwt->value,
        'metode_penggajian' => PayrollMethod::Hourly->value,
        'tanggal_bergabung' => '2026-08-10',
        'gaji_pokok' => 2_250_000,
        ...$overrides,
    ]);
}

test('periodic salary page excludes customs affairs and GA by department name', function () {
    $this->travelTo('2026-12-15');
    $admin = User::factory()->create(['role' => 6]);
    $company = Company::factory()->create(['name' => 'Periodic Company']);
    $jabatan = Jabatan::factory()->create(['name' => 'Operator']);
    $production = Department::factory()->create(['name' => 'Production']);
    $customs = Department::factory()->create(['name' => 'Customs Affairs']);
    $ga = Department::factory()->create(['name' => 'GA']);
    $eligible = periodicAdjustmentEmployee([
        'company_id' => $company->id,
        'department_id' => $production->id,
        'jabatan_id' => $jabatan->id,
    ]);
    periodicAdjustmentEmployee([
        'company_id' => $company->id,
        'department_id' => $customs->id,
        'jabatan_id' => $jabatan->id,
    ]);
    periodicAdjustmentEmployee([
        'company_id' => $company->id,
        'department_id' => $ga->id,
        'jabatan_id' => $jabatan->id,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.employees.salary-adjustments.index', [
            'tab' => 'periodic',
            'periodic_tenure' => 3,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('EmployeeSalaryAdjustmentIndex')
            ->where('initialTab', 'periodic')
            ->where('periodicMeta.recommendation', 2_300_000)
            ->where('periodicMeta.excluded_departments', ['Customs Affairs', 'GA'])
            ->has('periodicAdjustments.data', 1)
            ->where('periodicAdjustments.data.0.uuid', $eligible->uuid)
            ->where('periodicAdjustments.data.0.department', 'Production'));
});

test('periodic increment updates only eligible filtered employees and records history', function () {
    $this->travelTo('2026-12-15');
    $admin = User::factory()->create(['role' => 6]);
    $production = Department::factory()->create(['name' => 'Production']);
    $customs = Department::factory()->create(['name' => 'Customs Affairs']);
    $eligible = periodicAdjustmentEmployee(['department_id' => $production->id]);
    $excluded = periodicAdjustmentEmployee(['department_id' => $customs->id]);

    $this->actingAs($admin)
        ->post(route('admin.employees.salary-adjustments.periodic.increment'), [
            'periodic_tenure' => 3,
            'periodic_search' => '',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $history = SalaryAdjustmentHistory::query()->firstOrFail();

    expect($eligible->refresh()->gaji_pokok)->toBe(2_350_000)
        ->and($excluded->refresh()->gaji_pokok)->toBe(2_250_000)
        ->and($history)
        ->source->toBe('periodic_adjustment')
        ->old_base_salary->toBe(2_250_000)
        ->new_base_salary->toBe(2_350_000)
        ->base_salary_delta->toBe(100_000);
});

test('periodic individual edit rejects salary above recommendation then records valid edit', function () {
    $this->travelTo('2026-12-15');
    $admin = User::factory()->create(['role' => 7]);
    $department = Department::factory()->create(['name' => 'Production']);
    $employee = periodicAdjustmentEmployee(['department_id' => $department->id]);

    $this->actingAs($admin)
        ->put(route('admin.employees.salary-adjustments.periodic.update', $employee), [
            'periodic_tenure' => 3,
            'periodic_search' => '',
            'new_salary' => 2_300_001,
        ])
        ->assertSessionHasErrors('new_salary');

    expect($employee->refresh()->gaji_pokok)->toBe(2_250_000)
        ->and(SalaryAdjustmentHistory::query()->count())->toBe(0);

    $this->actingAs($admin)
        ->put(route('admin.employees.salary-adjustments.periodic.update', $employee), [
            'periodic_tenure' => 3,
            'periodic_search' => '',
            'new_salary' => 2_300_000,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $history = SalaryAdjustmentHistory::query()->firstOrFail();

    expect($employee->refresh()->gaji_pokok)->toBe(2_300_000)
        ->and($history)
        ->source->toBe('periodic_adjustment')
        ->base_salary_delta->toBe(50_000);
});

test('minimum salary adjustment is developer only and records history', function () {
    $this->travelTo('2026-12-15');
    $senior = User::factory()->create(['role' => 6]);
    $developer = User::factory()->create(['role' => 8]);
    $employee = Karyawan::factory()->create([
        'status_karyawan' => KaryawanStatus::Pkwt->value,
        'gaji_pokok' => 2_100_000,
    ]);

    $this->actingAs($senior)
        ->post(route('admin.employees.salary-adjustments.periodic.minimum'))
        ->assertForbidden();

    expect($employee->refresh()->gaji_pokok)->toBe(2_100_000);

    $this->actingAs($developer)
        ->post(route('admin.employees.salary-adjustments.periodic.minimum'))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $history = SalaryAdjustmentHistory::query()->firstOrFail();

    expect($employee->refresh()->gaji_pokok)->toBe(2_200_000)
        ->and($history)
        ->source->toBe('periodic_adjustment')
        ->old_base_salary->toBe(2_100_000)
        ->new_base_salary->toBe(2_200_000);
});

test('periodic salary list can be exported as excel', function () {
    $this->travelTo('2026-12-15');
    $admin = User::factory()->create(['role' => 6]);
    $department = Department::factory()->create(['name' => 'Production']);
    periodicAdjustmentEmployee(['department_id' => $department->id]);

    $this->actingAs($admin)
        ->get(route('admin.employees.salary-adjustments.periodic.export', [
            'tab' => 'periodic',
            'periodic_tenure' => 3,
        ]))
        ->assertOk()
        ->assertDownload();
});

test('periodic bulk increment can be undone as one operation', function () {
    $this->travelTo('2026-12-15');
    $admin = User::factory()->create(['role' => 6]);
    $department = Department::factory()->create(['name' => 'Production']);
    $employee = periodicAdjustmentEmployee(['department_id' => $department->id]);

    $this->actingAs($admin)
        ->post(route('admin.employees.salary-adjustments.periodic.increment'), [
            'periodic_tenure' => 3,
            'periodic_search' => '',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $history = SalaryAdjustmentHistory::query()
        ->where('source', 'periodic_adjustment')
        ->firstOrFail();
    $operationId = $history->raw_data['operation_id'];

    $this->actingAs($admin)
        ->post(route('admin.employees.salary-adjustments.periodic.undo'), [
            'operation_id' => $operationId,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($employee->refresh()->gaji_pokok)->toBe(2_250_000)
        ->and($history->refresh()->raw_data['undone_at'])->not->toBeNull()
        ->and(SalaryAdjustmentHistory::query()
            ->where('source', 'periodic_undo')
            ->where('karyawan_id', $employee->id)
            ->exists())->toBeTrue();
});

test('periodic undo is rejected without partial changes when salary changed afterward', function () {
    $this->travelTo('2026-12-15');
    $admin = User::factory()->create(['role' => 6]);
    $department = Department::factory()->create(['name' => 'Production']);
    $first = periodicAdjustmentEmployee([
        'nip' => 970101,
        'department_id' => $department->id,
    ]);
    $second = periodicAdjustmentEmployee([
        'nip' => 970102,
        'department_id' => $department->id,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.employees.salary-adjustments.periodic.increment'), [
            'periodic_tenure' => 3,
            'periodic_search' => '',
        ])
        ->assertSessionHasNoErrors();

    $history = SalaryAdjustmentHistory::query()
        ->where('source', 'periodic_adjustment')
        ->firstOrFail();
    $operationId = $history->raw_data['operation_id'];
    $second->update(['gaji_pokok' => 2_500_000]);

    $this->actingAs($admin)
        ->post(route('admin.employees.salary-adjustments.periodic.undo'), [
            'operation_id' => $operationId,
        ])
        ->assertSessionHasErrors('undo');

    expect($first->refresh()->gaji_pokok)->toBe(2_350_000)
        ->and($second->refresh()->gaji_pokok)->toBe(2_500_000)
        ->and(SalaryAdjustmentHistory::query()->where('source', 'periodic_undo')->count())->toBe(0);
});

test('periodic undo expires after seven days', function () {
    $this->travelTo('2026-12-15 10:00:00');
    $admin = User::factory()->create(['role' => 6]);
    $department = Department::factory()->create(['name' => 'Production']);
    $employee = periodicAdjustmentEmployee(['department_id' => $department->id]);

    $this->actingAs($admin)
        ->post(route('admin.employees.salary-adjustments.periodic.increment'), [
            'periodic_tenure' => 3,
            'periodic_search' => '',
        ])
        ->assertSessionHasNoErrors();

    $history = SalaryAdjustmentHistory::query()
        ->where('source', 'periodic_adjustment')
        ->firstOrFail();
    $operationId = $history->raw_data['operation_id'];

    $this->travelTo('2026-12-22 10:00:00');

    $this->actingAs($admin)
        ->post(route('admin.employees.salary-adjustments.periodic.undo'), [
            'operation_id' => $operationId,
        ])
        ->assertSessionHasErrors('undo');

    expect($employee->refresh()->gaji_pokok)->toBe(2_350_000);

    $this->withoutVite();
    $this->actingAs($admin)
        ->get(route('admin.employees.salary-adjustments.index', ['tab' => 'periodic']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('periodicOperations', 0)
            ->where('histories.data.0.undo_status', 'Undo kedaluwarsa'));
});

test('periodic salary routes are forbidden for admin', function () {
    $admin = User::factory()->create(['role' => 5]);

    $this->actingAs($admin)
        ->post(route('admin.employees.salary-adjustments.periodic.increment'), [
            'periodic_tenure' => 3,
        ])
        ->assertForbidden();
});
