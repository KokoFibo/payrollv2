<?php

use App\Enums\ApplicantStatus;
use App\Models\ApplicantCompany;
use App\Models\ApplicantData;
use App\Models\Company;
use App\Models\EmployeeFile;
use App\Models\Karyawan;
use App\Models\User;
use App\Support\Payroll\ApplicantFileStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['payroll.company_code' => 'factory']);
    Storage::fake('applicant_s3');
    Storage::fake('payroll_s3');

    prepareApplicantDatabase();
});

test('applicant list only contains records from the configured company', function () {
    $factory = createApplicantCompany('factory', 'Yifang Factory');
    $office = createApplicantCompany('office', 'Yifang Office');
    createApplicant($factory, ['nama' => 'Factory Candidate']);
    createApplicant($office, ['nama' => 'Office Candidate']);

    $this->actingAs(User::factory()->create(['role' => 6]))
        ->get(route('admin.applicants.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ApplicantIndex')
            ->where('applicants.total', 1)
            ->where('applicants.data.0.nama', 'Factory Candidate'));
});

test('applicant status can be changed without creating an employee', function () {
    $company = createApplicantCompany('factory', 'Yifang Factory');
    $applicant = createApplicant($company);

    $this->actingAs(User::factory()->create(['role' => 6]))
        ->patch(route('admin.applicants.status.update', $applicant->id), [
            'status' => ApplicantStatus::Interview->value,
        ])
        ->assertRedirect();

    expect($applicant->fresh()->recruitment_status)->toBe(ApplicantStatus::Interview)
        ->and(Karyawan::withoutGlobalScopes()->count())->toBe(0);
});

test('accepting applicant creates employee without company and copies files', function () {
    $this->travelTo('2026-11-28 10:00:00');
    $company = createApplicantCompany('factory', 'Yifang Factory');
    $applicant = createApplicant($company, [
        'nama' => 'Accepted Candidate',
        'email' => 'accepted@example.com',
        'jenis_identitas' => 'Passport',
        'no_identitas' => 'A1234567',
        'etnis' => 'Jawa',
    ]);

    Storage::disk('applicant_s3')->put(
        "Applicants/factory/{$applicant->applicant_id}/ktp-file.webp",
        'source-image',
    );
    $applicant->files()->create([
        'type' => 'ktp',
        'originalName' => 'ktp.webp',
        'filename' => "Applicants/factory/{$applicant->applicant_id}/ktp-file.webp",
    ]);

    $this->actingAs(User::factory()->create(['role' => 6]))
        ->patch(route('admin.applicants.status.update', $applicant->id), [
            'status' => ApplicantStatus::Accepted->value,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $employee = Karyawan::withoutGlobalScopes()
        ->where('source_applicant_id', $applicant->id)
        ->firstOrFail();
    $file = EmployeeFile::query()->where('karyawan_id', $employee->id)->firstOrFail();

    expect($employee->nama)->toBe('Accepted Candidate')
        ->and($employee->email)->toBe('accepted@example.com')
        ->and($employee->id_file_karyawan)->toBe($applicant->applicant_id)
        ->and($employee->tanggal_bergabung?->toDateString())->toBe('2026-11-28')
        ->and($employee->jenis_identitas)->toBe('Paspor')
        ->and($employee->etnis?->name)->toBe('Jawa')
        ->and($employee->company_id)->toBeNull()
        ->and($employee->directorate_id)->toBeNull()
        ->and($employee->department_id)->toBeNull()
        ->and($employee->jabatan_id)->toBeNull()
        ->and($employee->gaji_pokok)->toBeNull()
        ->and($applicant->fresh()->recruitment_status)->toBe(ApplicantStatus::Accepted)
        ->and(Company::query()->count())->toBe(0)
        ->and($file->path)->toStartWith("employees/factory/{$applicant->applicant_id}/")
        ->and(Storage::disk('payroll_s3')->exists($file->path))->toBeTrue();

    $this->actingAs(User::factory()->create(['role' => 6]))
        ->patch(route('admin.applicants.status.update', $applicant->id), [
            'status' => ApplicantStatus::Accepted->value,
        ])
        ->assertRedirect();

    expect(Karyawan::withoutGlobalScopes()->where('source_applicant_id', $applicant->id)->count())->toBe(1)
        ->and(EmployeeFile::query()->where('karyawan_id', $employee->id)->count())->toBe(1);
});

test('admin can upload and replace a pdf employee document in the payroll bucket', function () {
    $company = createPayrollCompany('factory', 'Yifang Factory');
    $employee = createEmployee($company, ['id_file_karyawan' => 'APDOCUMENT1']);
    $oldPath = 'employees/factory/APDOCUMENT1/cv-old.pdf';
    Storage::disk('payroll_s3')->put($oldPath, 'old-content');
    $file = EmployeeFile::query()->create([
        'karyawan_id' => $employee->id,
        'type' => 'cv',
        'original_name' => 'CV lama.pdf',
        'path' => $oldPath,
        'mime_type' => 'application/pdf',
        'file_size' => 10,
        'source' => 'applicant',
    ]);
    $admin = User::factory()->create(['role' => 6]);

    $this->actingAs($admin)
        ->post(route('admin.employees.files.update', [$employee->uuid, $file->id]), [
            '_method' => 'put',
            'file' => UploadedFile::fake()->create('CV baru.pdf', 100, 'application/pdf'),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $file->refresh();

    expect($file->original_name)->toBe('CV baru.pdf')
        ->and($file->source)->toBe('admin')
        ->and($file->path)->toStartWith('employees/factory/APDOCUMENT1/cv-')
        ->and($file->path)->not->toBe($oldPath)
        ->and(Storage::disk('payroll_s3')->exists($oldPath))->toBeFalse()
        ->and(Storage::disk('payroll_s3')->exists($file->path))->toBeTrue();
});

test('employee document upload cannot exceed the applicant folder limit', function () {
    $company = createPayrollCompany('factory', 'Yifang Factory');
    $employee = createEmployee($company, ['id_file_karyawan' => 'APDOCUMENT3']);

    foreach (['first', 'second'] as $name) {
        EmployeeFile::query()->create([
            'karyawan_id' => $employee->id,
            'type' => 'ktp',
            'original_name' => "{$name}.webp",
            'path' => "employees/factory/APDOCUMENT3/{$name}.webp",
            'mime_type' => 'image/webp',
            'file_size' => 10,
            'source' => 'applicant',
        ]);
    }

    $this->actingAs(User::factory()->create(['role' => 6]))
        ->post(route('admin.employees.files.store', $employee->uuid), [
            'type' => 'ktp',
            'file' => UploadedFile::fake()->create('third.pdf', 100, 'application/pdf'),
        ])
        ->assertSessionHasErrors('file');

    expect($employee->files()->where('type', 'ktp')->count())->toBe(2);
});

test('deleting employee file only removes the payroll copy', function () {
    $company = createPayrollCompany('factory', 'Yifang Factory');
    $employee = createEmployee($company, ['id_file_karyawan' => 'APDOCUMENT2']);
    $payrollPath = 'employees/factory/APDOCUMENT2/ktp-payroll.webp';
    $applicantPath = 'Applicants/factory/APDOCUMENT2/ktp-source.webp';
    Storage::disk('payroll_s3')->put($payrollPath, 'payroll-content');
    Storage::disk('applicant_s3')->put($applicantPath, 'applicant-content');
    $file = EmployeeFile::query()->create([
        'karyawan_id' => $employee->id,
        'type' => 'ktp',
        'original_name' => 'ktp.webp',
        'path' => $payrollPath,
        'mime_type' => 'image/webp',
        'file_size' => 10,
        'source' => 'applicant',
    ]);

    $this->actingAs(User::factory()->create(['role' => 6]))
        ->delete(route('admin.employees.files.destroy', [$employee->uuid, $file->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(EmployeeFile::query()->find($file->id))->toBeNull()
        ->and(Storage::disk('payroll_s3')->exists($payrollPath))->toBeFalse()
        ->and(Storage::disk('applicant_s3')->exists($applicantPath))->toBeTrue();
});

test('deleting applicant permanently removes database rows and source bucket files', function () {
    $company = createApplicantCompany('factory', 'Yifang Factory');
    $applicant = createApplicant($company);
    $path = "Applicants/factory/{$applicant->applicant_id}/ktp-file.webp";
    $orphanPath = "Applicants/factory/{$applicant->applicant_id}/orphan-file.webp";

    Storage::disk('applicant_s3')->put($path, 'source-image');
    Storage::disk('applicant_s3')->put($orphanPath, 'orphan-image');
    $applicant->files()->create([
        'type' => 'ktp',
        'originalName' => 'ktp.webp',
        'filename' => $path,
    ]);

    $user = User::factory()->create(['role' => 7]);

    expect($user->can('delete-applicants'))->toBeTrue();

    $this->actingAs($user)
        ->delete(route('admin.applicants.destroy', $applicant->id))
        ->assertRedirect(route('admin.applicants.index'));

    expect(ApplicantData::query()->find($applicant->id))->toBeNull()
        ->and(Storage::disk('applicant_s3')->exists($path))->toBeFalse()
        ->and(Storage::disk('applicant_s3')->exists($orphanPath))->toBeFalse();
});

test('employee list is scoped to configured company and detail includes copied files', function () {
    $factory = createApplicantCompany('factory', 'Yifang Factory');
    $factoryPayroll = createPayrollCompany('factory', 'Yifang Factory');
    $officePayroll = createPayrollCompany('office', 'Yifang Office');
    $factoryEmployee = createEmployee($factoryPayroll, ['nama' => 'Factory Employee']);
    createEmployee($officePayroll, ['nama' => 'Office Employee']);
    EmployeeFile::query()->create([
        'karyawan_id' => $factoryEmployee->id,
        'type' => 'ktp',
        'original_name' => 'ktp.webp',
        'path' => 'employees/factory/1/ktp.webp',
        'mime_type' => 'image/webp',
        'file_size' => 100,
        'source' => 'applicant',
        'source_file_id' => 1,
    ]);

    $user = User::factory()->create(['role' => 6]);

    $this->actingAs($user)
        ->get(route('admin.employees.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('karyawans.total', 1)
            ->where('karyawans.data.0.nama', 'Factory Employee'));

    $this->actingAs($user)
        ->get(route('admin.employees.show', $factoryEmployee->uuid))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Employees/Show')
            ->where('employee.uuid', $factoryEmployee->uuid)
            ->where('employee.nama', 'Factory Employee')
            ->has('files', 1));
});

test('employee detail resolves legacy bucket files through the employee reference', function () {
    config(['payroll.files.visibility' => 'public']);
    $company = createPayrollCompany('factory', 'Yifang Factory');
    $employee = createEmployee($company, ['id_file_karyawan' => 'LEGACY-DOC-001']);
    $otherEmployee = createEmployee($company, ['id_file_karyawan' => 'OTHER-DOC-001']);
    Storage::disk('payroll_s3')->put(
        'Applicants/LEGACY-DOC-001/ktp.webp',
        'legacy-content',
    );
    $file = EmployeeFile::query()->create([
        'karyawan_id' => $otherEmployee->id,
        'type' => 'ktp',
        'original_name' => 'ktp.webp',
        'path' => 'employees/factory/LEGACY-DOC-001/ktp.webp',
        'mime_type' => 'image/webp',
        'file_size' => 100,
        'source' => 'applicant',
        'source_file_id' => 9,
    ]);
    $url = app(ApplicantFileStorage::class)->payrollUrl($file, $employee);

    $this->actingAs(User::factory()->create(['role' => 6]))
        ->get(route('admin.employees.show', $employee->uuid))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Employees/Show')
            ->has('files', 1)
            ->where('files.0.id', $file->id)
            ->where('files.0.editable', false));

    expect($url)->toBeString();
});

test('admin cannot permanently delete applicant', function () {
    $company = createApplicantCompany('factory', 'Yifang Factory');
    $applicant = createApplicant($company);

    $this->actingAs(User::factory()->create(['role' => 6]))
        ->delete(route('admin.applicants.destroy', $applicant->id))
        ->assertForbidden();

    expect(ApplicantData::query()->find($applicant->id))->not->toBeNull();
});

function prepareApplicantDatabase(): void
{
    $connection = DB::connection('applicant');

    if (
        $connection->getDatabaseName() !== 'payroll_test'
        || $connection->getTablePrefix() !== 'test_applicant_'
    ) {
        throw new RuntimeException(
            'Applicant test tables must use payroll_test with the test_applicant_ prefix.',
        );
    }

    Schema::connection('applicant')->dropIfExists('applicant_password_resets');
    Schema::connection('applicant')->dropIfExists('applicantfiles');
    Schema::connection('applicant')->dropIfExists('applicantdatas');
    Schema::connection('applicant')->dropIfExists('companies');

    Schema::connection('applicant')->create('companies', function ($table): void {
        $table->id();
        $table->string('code', 30)->unique();
        $table->string('name');
        $table->boolean('is_active')->default(true);
        $table->timestamps();
    });

    Schema::connection('applicant')->create('applicantdatas', function ($table): void {
        $table->id();
        $table->foreignId('company_id')->nullable();
        $table->string('applicant_id');
        $table->string('email');
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password');
        foreach ([
            'nama', 'hp', 'telp', 'tempat_lahir', 'gender', 'status_pernikahan',
            'golongan_darah', 'agama', 'etnis', 'nama_contact_darurat',
            'contact_darurat_1', 'hubungan_1', 'nama_contact_darurat_2',
            'contact_darurat_2', 'hubungan_2', 'jenis_identitas', 'no_identitas',
            'alamat_identitas', 'alamat_tinggal_sekarang',
        ] as $column) {
            $table->string($column)->nullable();
        }
        $table->date('tgl_lahir')->nullable();
        $table->string('ptkp')->nullable();
        $table->integer('status')->default(0);
        $table->string('recruitment_status', 30)->default('applied')->index();
        $table->string('pendidikan')->nullable();
        $table->string('jurusan')->nullable();
        $table->string('nama_kampus')->nullable();
        $table->rememberToken();
        $table->timestamps();
    });

    Schema::connection('applicant')->create('applicantfiles', function ($table): void {
        $table->id();
        $table->string('id_karyawan');
        $table->string('type', 30)->nullable();
        $table->string('originalName');
        $table->string('filename');
        $table->timestamps();
    });

    Schema::connection('applicant')->create('applicant_password_resets', function ($table): void {
        $table->unsignedBigInteger('applicant_data_id')->primary();
        $table->char('token_hash', 64);
        $table->timestamp('created_at')->nullable();
    });
}

function createApplicantCompany(string $code, string $name): ApplicantCompany
{
    return ApplicantCompany::query()->create([
        'code' => $code,
        'name' => $name,
        'is_active' => true,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createApplicant(ApplicantCompany $company, array $attributes = []): ApplicantData
{
    $applicant = new ApplicantData;
    $applicant->fill([
        'company_id' => $company->id,
        'applicant_id' => 'AP'.fake()->unique()->numerify('##########'),
        'email' => fake()->unique()->safeEmail(),
        'nama' => 'Candidate',
        'status' => 1,
        'recruitment_status' => ApplicantStatus::Applied,
        ...$attributes,
    ]);
    $applicant->forceFill(['password' => bcrypt('password')])->save();

    return $applicant;
}

function createPayrollCompany(string $code, string $name): Company
{
    return Company::factory()->create([
        'code' => $code,
        'name' => $name,
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function createEmployee(Company $company, array $attributes = []): Karyawan
{
    return Karyawan::withoutGlobalScopes()->create([
        'nip' => fake()->unique()->numberBetween(1, 999999),
        'nama' => 'Employee',
        'email' => fake()->unique()->safeEmail(),
        'status_karyawan' => 'PKWT',
        'company_id' => $company->id,
        'outsource' => 'OS',
        'tanggal_update' => now()->toDateString(),
        ...$attributes,
    ]);
}
