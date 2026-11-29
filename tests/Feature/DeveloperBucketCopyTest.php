<?php

use App\Models\Company;
use App\Models\EmployeeFile;
use App\Models\Karyawan;
use App\Models\User;
use App\Support\Payroll\BucketUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config(['payroll.company_code' => 'factory']);
    Storage::fake('legacy_payroll_s3');
    Storage::fake('payroll_s3');
});

test('developer settings exposes the hard coded legacy bucket copy feature', function () {
    Karyawan::factory()->create([
        'company_id' => Company::factory(),
        'id_file_karyawan' => 'APLEGACY0',
    ]);

    $this->actingAs(User::factory()->create(['role' => 8]))
        ->get(route('admin.developer-settings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('DeveloperSettings/Index')
            ->where('legacyBucketCopy.source_bucket', 'yifang-payroll')
            ->where('legacyBucketCopy.source_pattern', 'Applicants/{id_file_karyawan}/')
            ->where('legacyBucketCopy.eligible_employees', 1));
});

test('legacy bucket batch copies files and creates employee file metadata', function () {
    $employee = Karyawan::factory()->create([
        'company_id' => Company::factory(),
        'id_file_karyawan' => 'APLEGACY1',
    ]);
    Storage::disk('legacy_payroll_s3')->put(
        'Applicants/APLEGACY1/ktp-source.webp',
        'legacy-image',
    );

    $this->actingAs(User::factory()->create(['role' => 8]))
        ->postJson(route('admin.developer-settings.copy-legacy-bucket.batch'), [
            'offset' => 0,
            'limit' => 25,
        ])
        ->assertOk()
        ->assertJson([
            'source_bucket' => 'yifang-payroll',
            'total_employees' => 1,
            'processed_employees' => 1,
            'has_more' => false,
            'files_copied' => 1,
            'files_skipped' => 0,
        ]);

    $target = 'employees/factory/APLEGACY1/ktp-source.webp';
    $file = EmployeeFile::query()
        ->where('karyawan_id', $employee->id)
        ->where('path', $target)
        ->firstOrFail();

    expect(Storage::disk('payroll_s3')->exists($target))->toBeTrue()
        ->and(Storage::disk('legacy_payroll_s3')->exists('Applicants/APLEGACY1/ktp-source.webp'))->toBeTrue()
        ->and($file->type)->toBe('ktp')
        ->and($file->source)->toBe('legacy');

    $this->actingAs(User::factory()->create(['role' => 8]))
        ->postJson(route('admin.developer-settings.copy-legacy-bucket.batch'), [
            'offset' => 0,
            'limit' => 25,
        ])
        ->assertOk()
        ->assertJson([
            'files_copied' => 0,
            'files_skipped' => 1,
        ]);

    expect(EmployeeFile::query()->where('karyawan_id', $employee->id)->count())->toBe(1);
});

test('legacy bucket copy can target selected new employee nips without scanning all employees', function () {
    $selected = Karyawan::factory()->create([
        'nip' => 880001,
        'company_id' => Company::factory(),
        'id_file_karyawan' => 'APSELECTED1',
    ]);
    $other = Karyawan::factory()->create([
        'nip' => 880002,
        'company_id' => Company::factory(),
        'id_file_karyawan' => 'APOTHER1',
    ]);
    Storage::disk('legacy_payroll_s3')->put(
        'Applicants/APSELECTED1/ktp-selected.webp',
        'selected-image',
    );
    Storage::disk('legacy_payroll_s3')->put(
        'Applicants/APOTHER1/ktp-other.webp',
        'other-image',
    );

    $this->actingAs(User::factory()->create(['role' => 8]))
        ->postJson(route('admin.developer-settings.copy-legacy-bucket.batch'), [
            'nips' => [880001, 889999],
        ])
        ->assertOk()
        ->assertJsonPath('total_employees', 1)
        ->assertJsonPath('processed_employees', 1)
        ->assertJsonPath('files_copied', 1)
        ->assertJsonPath('not_found_nips.0', 889999);

    expect(EmployeeFile::query()->where('karyawan_id', $selected->id)->count())->toBe(1)
        ->and(EmployeeFile::query()->where('karyawan_id', $other->id)->count())->toBe(0)
        ->and(Storage::disk('payroll_s3')->exists(
            'employees/factory/APSELECTED1/ktp-selected.webp',
        ))->toBeTrue();
});

test('non developer cannot copy the legacy payroll bucket', function () {
    $this->actingAs(User::factory()->create(['role' => 7]))
        ->postJson(route('admin.developer-settings.copy-legacy-bucket.batch'), [
            'offset' => 0,
            'limit' => 25,
        ])
        ->assertForbidden();
});

test('developer can load total usage for all configured buckets', function () {
    $this->mock(BucketUsageService::class, function (MockInterface $mock): void {
        $mock->shouldReceive('all')
            ->once()
            ->with(false)
            ->andReturn([
                'buckets' => [
                    [
                        'key' => 'applicant_s3',
                        'label' => 'Applicant',
                        'bucket' => 'applicant-bucket',
                        'objects' => 10,
                        'bytes' => 1024,
                        'formatted' => '1.00 KB',
                        'error' => null,
                    ],
                    [
                        'key' => 'payroll_s3',
                        'label' => 'Payroll',
                        'bucket' => 'payroll-bucket',
                        'objects' => 20,
                        'bytes' => 2048,
                        'formatted' => '2.00 KB',
                        'error' => null,
                    ],
                ],
                'total_bytes' => 3072,
                'total_formatted' => '3.00 KB',
            ]);
    });

    $this->actingAs(User::factory()->create(['role' => 8]))
        ->getJson(route('admin.developer-settings.bucket-usage'))
        ->assertOk()
        ->assertJson([
            'total_bytes' => 3072,
            'total_formatted' => '3.00 KB',
        ])
        ->assertJsonCount(2, 'buckets');
});
