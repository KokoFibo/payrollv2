<?php

use App\Models\Company;
use App\Models\Karyawan;
use App\Models\PayrollAdjustment;
use App\Models\PayrollVariable;
use App\Models\User;
use App\Support\Payroll\PayrollAdjustmentImportService;
use App\Support\Payroll\PayrollAdjustmentSourceReader;
use App\Support\Payroll\PayrollService;
use App\Support\PayrollAuditService;
use Mockery\MockInterface;

test('source import creates adjustments and re-import does not duplicate them', function () {
    $company = Company::factory()->create(['code' => 'factory', 'name' => 'Yifang Factory']);
    $employee = Karyawan::factory()->create([
        'company_id' => $company->id,
        'nip' => 12345,
    ]);
    $developer = User::factory()->create(['role' => 8]);
    $sourceRows = collect([
        (object) [
            'source_id' => 1,
            'source_employee_id' => 'source-uuid',
            'source_nip' => 12345,
            'tanggal' => '2026-11-25',
            'uang_makan' => 0,
            'bonus_lain' => 100000,
            'baju_esd' => 0,
            'gelas' => 0,
            'sandal' => 25000,
            'seragam' => 0,
            'sport_bra' => 0,
            'hijab_instan' => 0,
            'id_card_hilang' => 0,
            'masker_hijau' => 0,
            'potongan_lain' => 0,
            'thr' => 0,
        ],
    ]);
    $reader = Mockery::mock(PayrollAdjustmentSourceReader::class);
    $reader->shouldReceive('all')->times(3)->andReturn($sourceRows);
    $reader->shouldReceive('sourceDatabase')->andReturn('payrollok');
    $service = new PayrollAdjustmentImportService(
        $reader,
        app(PayrollService::class),
        app(PayrollAuditService::class),
    );

    $preview = $service->preview();
    $first = $service->import($developer);
    $second = $service->import($developer);

    expect($preview['source_rows'])->toBe(1)
        ->and($preview['matched_rows'])->toBe(1)
        ->and($preview['planned_adjustments'])->toBe(2)
        ->and($first['created'])->toBe(2)
        ->and($first['variables_created'])->toBe(2)
        ->and($second['created'])->toBe(0)
        ->and($second['unchanged'])->toBe(2)
        ->and(PayrollVariable::query()->whereIn('name', ['Bonus Lain', 'Sandal'])->count())->toBe(2)
        ->and(PayrollAdjustment::query()->where('karyawan_id', $employee->id)->count())->toBe(2)
        ->and((int) PayrollAdjustment::query()->where('name', 'Bonus Lain')->value('amount'))->toBe(100000);
});

test('source rows without a matching target employee are reported and skipped', function () {
    $reader = Mockery::mock(PayrollAdjustmentSourceReader::class, function (MockInterface $mock): void {
        $mock->shouldReceive('all')->once()->andReturn(collect([
            (object) [
                'source_id' => 2,
                'source_employee_id' => 'missing-uuid',
                'source_nip' => 999999,
                'tanggal' => '2026-11-25',
                'uang_makan' => 0,
                'bonus_lain' => 0,
                'baju_esd' => 0,
                'gelas' => 0,
                'sandal' => 0,
                'seragam' => 10000,
                'sport_bra' => 0,
                'hijab_instan' => 0,
                'id_card_hilang' => 0,
                'masker_hijau' => 0,
                'potongan_lain' => 0,
                'thr' => 0,
            ],
        ]));
        $mock->shouldReceive('sourceDatabase')->andReturn('payrollok');
    });
    $service = new PayrollAdjustmentImportService(
        $reader,
        app(PayrollService::class),
        app(PayrollAuditService::class),
    );

    $preview = $service->preview();

    expect($preview['matched_rows'])->toBe(0)
        ->and($preview['unmatched_rows'])->toBe(1)
        ->and($preview['planned_adjustments'])->toBe(0);
});

test('non developer cannot import payroll adjustments from source database', function () {
    $superAdmin = User::factory()->create(['role' => 7]);

    $this->actingAs($superAdmin)
        ->post(route('admin.developer-settings.payroll-adjustments.import'))
        ->assertForbidden();
});
