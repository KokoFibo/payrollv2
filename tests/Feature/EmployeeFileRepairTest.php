<?php

use App\Enums\KaryawanStatus;
use App\Models\Company;
use App\Models\EmployeeFile;
use App\Models\Karyawan;
use App\Models\User;
use App\Support\Payroll\EmployeeFileRepairService;

test('document mapping is repaired from the employee file reference path', function () {
    $company = Company::factory()->create(['code' => 'factory', 'name' => 'Yifang Factory']);
    $target = Karyawan::factory()->create([
        'company_id' => $company->id,
        'id_file_karyawan' => 'TARGET-001',
    ]);
    $wrongEmployee = Karyawan::factory()->create([
        'company_id' => $company->id,
        'id_file_karyawan' => 'WRONG-001',
    ]);
    $file = EmployeeFile::query()->create([
        'karyawan_id' => $wrongEmployee->id,
        'type' => 'ktp',
        'original_name' => 'ktp.webp',
        'path' => 'employees/factory/TARGET-001/ktp.webp',
        'mime_type' => 'image/webp',
        'file_size' => 100,
        'source' => 'applicant',
        'source_file_id' => 1,
    ]);
    $developer = User::factory()->create(['role' => 8]);
    $service = app(EmployeeFileRepairService::class);

    $preview = $service->preview();
    $result = $service->repair($developer);

    expect($preview['total_files'])->toBe(1)
        ->and($preview['candidate_files'])->toBe(1)
        ->and($preview['conflict_count'])->toBe(0)
        ->and($result['repaired'])->toBe(1)
        ->and($result['connected_files'])->toBe(1)
        ->and($result['orphan_files'])->toBe(0)
        ->and($file->refresh()->karyawan_id)->toBe($target->id);
});

test('document repair refuses conflicting source file ids', function () {
    $company = Company::factory()->create(['code' => 'factory', 'name' => 'Yifang Factory']);
    $target = Karyawan::factory()->create([
        'company_id' => $company->id,
        'id_file_karyawan' => 'TARGET-002',
    ]);
    $wrongEmployee = Karyawan::factory()->create([
        'company_id' => $company->id,
        'id_file_karyawan' => 'WRONG-002',
    ]);
    EmployeeFile::query()->create([
        'karyawan_id' => $target->id,
        'type' => 'ktp',
        'original_name' => 'ktp.webp',
        'path' => 'employees/factory/TARGET-002/ktp.webp',
        'mime_type' => 'image/webp',
        'file_size' => 100,
        'source' => 'applicant',
        'source_file_id' => 2,
    ]);
    EmployeeFile::query()->create([
        'karyawan_id' => $wrongEmployee->id,
        'type' => 'ktp',
        'original_name' => 'ktp-duplicate.webp',
        'path' => 'employees/factory/TARGET-002/ktp-duplicate.webp',
        'mime_type' => 'image/webp',
        'file_size' => 100,
        'source' => 'applicant',
        'source_file_id' => 2,
    ]);
    $service = app(EmployeeFileRepairService::class);

    $preview = $service->preview();

    expect($preview['conflict_count'])->toBe(1);
    expect(fn () => $service->repair(User::factory()->create(['role' => 8])))
        ->toThrow(RuntimeException::class);
});

test('preview returns employees sharing the same document reference', function () {
    $company = Company::factory()->create(['code' => 'factory', 'name' => 'Yifang Factory']);
    Karyawan::factory()->count(2)->sequence(
        [
            'nip' => '10001',
            'nama' => 'Karyawan Pertama',
            'status_karyawan' => KaryawanStatus::Pkwt->value,
        ],
        [
            'nip' => '10002',
            'nama' => 'Karyawan Kedua',
            'status_karyawan' => KaryawanStatus::Resigned->value,
        ],
    )->create([
        'company_id' => $company->id,
        'id_file_karyawan' => 'DUPLICATE-001',
    ]);
    $developer = User::factory()->create(['role' => 8]);

    $response = $this->actingAs($developer)
        ->getJson(route('admin.developer-settings.employee-files.preview'));

    $response->assertOk()
        ->assertJsonPath('ambiguous_reference_count', 1)
        ->assertJsonPath('rehire_reference_count', 1)
        ->assertJsonPath('unresolved_ambiguous_reference_count', 0)
        ->assertJsonPath('ambiguous_references.0.reference', 'duplicate-001')
        ->assertJsonPath('ambiguous_references.0.employee_count', 2)
        ->assertJsonPath('ambiguous_references.0.classification', 'rehire')
        ->assertJsonPath('ambiguous_references.0.resolved_nip', '10001')
        ->assertJsonCount(2, 'ambiguous_references.0.employees');
});

test('document repair maps a rehire reference to the active employee', function () {
    $company = Company::factory()->create(['code' => 'factory', 'name' => 'Yifang Factory']);
    $activeEmployee = Karyawan::factory()->create([
        'company_id' => $company->id,
        'id_file_karyawan' => 'REHIRE-001',
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);
    $resignedEmployee = Karyawan::factory()->create([
        'company_id' => $company->id,
        'id_file_karyawan' => 'REHIRE-001',
        'status_karyawan' => KaryawanStatus::Resigned->value,
    ]);
    $file = EmployeeFile::query()->create([
        'karyawan_id' => $resignedEmployee->id,
        'type' => 'ktp',
        'original_name' => 'ktp.webp',
        'path' => 'employees/factory/REHIRE-001/ktp.webp',
        'mime_type' => 'image/webp',
        'file_size' => 100,
        'source' => 'applicant',
        'source_file_id' => 5,
    ]);
    $service = app(EmployeeFileRepairService::class);

    $preview = $service->preview();
    $result = $service->repair(User::factory()->create(['role' => 8]));

    expect($preview['candidate_files'])->toBe(1)
        ->and($preview['rehire_reference_count'])->toBe(1)
        ->and($preview['rehire_reference_files'])->toBe(1)
        ->and($preview['unresolved_ambiguous_reference_files'])->toBe(0)
        ->and($result['repaired'])->toBe(1)
        ->and($file->refresh()->karyawan_id)->toBe($activeEmployee->id);
});

test('document repair skips duplicate references without one active employee', function () {
    $company = Company::factory()->create(['code' => 'factory', 'name' => 'Yifang Factory']);
    Karyawan::factory()->count(2)->create([
        'company_id' => $company->id,
        'id_file_karyawan' => 'AMBIGUOUS-001',
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);
    $currentEmployee = Karyawan::factory()->create([
        'company_id' => $company->id,
        'id_file_karyawan' => 'CURRENT-001',
    ]);
    $file = EmployeeFile::query()->create([
        'karyawan_id' => $currentEmployee->id,
        'type' => 'ktp',
        'original_name' => 'ktp.webp',
        'path' => 'employees/factory/AMBIGUOUS-001/ktp.webp',
        'mime_type' => 'image/webp',
        'file_size' => 100,
        'source' => 'applicant',
        'source_file_id' => 6,
    ]);
    $service = app(EmployeeFileRepairService::class);

    $preview = $service->preview();
    $result = $service->repair(User::factory()->create(['role' => 8]));

    expect($preview['candidate_files'])->toBe(0)
        ->and($preview['unresolved_ambiguous_reference_count'])->toBe(1)
        ->and($preview['unresolved_ambiguous_reference_files'])->toBe(1)
        ->and($result['repaired'])->toBe(0)
        ->and($result['unresolved_ambiguous_reference_files'])->toBe(1)
        ->and($file->refresh()->karyawan_id)->toBe($currentEmployee->id);
});

test('non developer cannot repair employee document mappings', function () {
    $superAdmin = User::factory()->create(['role' => 7]);

    $this->actingAs($superAdmin)
        ->post(route('admin.developer-settings.employee-files.repair'))
        ->assertForbidden();
});
