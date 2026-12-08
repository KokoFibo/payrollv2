<?php

use App\Enums\KaryawanStatus;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Support\Facades\Http;

function fakeGeminiPlan(array $plan): void
{
    config()->set('services.gemini.api_key', 'test-gemini-key');
    config()->set('services.gemini.model', 'gemini-3.5-flash-lite');
    Http::fake([
        '*generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode($plan, JSON_THROW_ON_ERROR),
                    ]],
                ],
            ]],
        ]),
    ]);
}

test('developer employee ai search returns dynamic columns and compiled query', function () {
    $developer = User::factory()->create(['role' => 8]);
    $department = Department::factory()->create(['name' => 'Finance']);
    Karyawan::factory()->create([
        'nip' => 6101,
        'nama' => 'Ai Search Employee',
        'department_id' => $department->id,
        'status_karyawan' => KaryawanStatus::Pkwt->value,
        'pendidikan' => 'S1',
        'jurusan' => 'Akuntansi',
        'nama_kampus' => 'Universitas Indonesia',
    ]);
    fakeGeminiPlan([
        'select' => ['nip', 'nama', 'department_name', 'pendidikan', 'jurusan', 'nama_kampus'],
        'filters' => [[
            'field' => 'department_name',
            'operator' => '=',
            'value' => 'Finance',
        ]],
        'sorts' => [['field' => 'nip', 'direction' => 'asc']],
    ]);

    $response = $this->actingAs($developer)
        ->postJson(route('admin.employees.ai-search.search'), [
            'prompt' => 'Tampilkan S1 Akuntansi di Finance',
            'page' => 1,
            'per_page' => 25,
        ])
        ->assertOk()
        ->assertJsonPath('rows.0.nip', '6101')
        ->assertJsonPath('rows.0.department_name', 'Finance')
        ->assertJsonPath('rows.0.pendidikan', 'S1')
        ->assertJsonPath('columns.4.label', 'Jurusan')
        ->assertJsonStructure([
            'query_token',
            'query' => ['sql', 'bindings'],
        ]);

    expect($response->json('query.sql'))->toContain('select');
});

test('employee ai search normalizes scalar and delimited IN filter values', function () {
    $developer = User::factory()->create(['role' => 8]);
    $finance = Department::factory()->create(['name' => 'Finance']);
    $accounting = Department::factory()->create(['name' => 'Accounting']);
    Karyawan::factory()->create([
        'nip' => 6111,
        'nama' => 'Finance Employee',
        'department_id' => $finance->id,
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);
    Karyawan::factory()->create([
        'nip' => 6112,
        'nama' => 'Accounting Employee',
        'department_id' => $accounting->id,
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);
    fakeGeminiPlan([
        'select' => ['nip', 'nama', 'department_name'],
        'filters' => [[
            'field' => 'department_name',
            'operator' => 'in',
            'value' => 'Finance, Accounting',
        ]],
        'sorts' => [['field' => 'nip', 'direction' => 'asc']],
    ]);

    $this->actingAs($developer)
        ->postJson(route('admin.employees.ai-search.search'), [
            'prompt' => 'Tampilkan karyawan Finance atau Accounting',
        ])
        ->assertOk()
        ->assertJsonCount(2, 'rows')
        ->assertJsonPath('rows.0.department_name', 'Finance')
        ->assertJsonPath('rows.1.department_name', 'Accounting');
});

test('employee ai search ignores an empty IN filter instead of failing', function () {
    $developer = User::factory()->create(['role' => 8]);
    Karyawan::factory()->create([
        'nip' => 6121,
        'nama' => 'Active Employee Without IN Filter',
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);
    fakeGeminiPlan([
        'select' => ['nip', 'nama'],
        'filters' => [[
            'field' => 'department_name',
            'operator' => 'in',
            'value' => [],
        ]],
        'sorts' => [],
    ]);

    $this->actingAs($developer)
        ->postJson(route('admin.employees.ai-search.search'), [
            'prompt' => 'Tampilkan karyawan',
        ])
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.nip', '6121')
        ->assertJsonMissingValidationErrors('prompt');
});

test('employee ai search defaults to active employees', function () {
    $developer = User::factory()->create(['role' => 8]);
    Karyawan::factory()->create([
        'nip' => 6151,
        'nama' => 'Active Default Search',
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);
    Karyawan::factory()->create([
        'nip' => 6152,
        'nama' => 'Resigned Default Search',
        'status_karyawan' => KaryawanStatus::Resigned->value,
        'tanggal_resigned' => '2026-11-01',
    ]);
    fakeGeminiPlan([
        'select' => ['nip', 'nama', 'status_karyawan'],
        'filters' => [],
        'sorts' => [['field' => 'nip', 'direction' => 'asc']],
    ]);

    $this->actingAs($developer)
        ->postJson(route('admin.employees.ai-search.search'), [
            'prompt' => 'Tampilkan semua karyawan',
        ])
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.nip', '6151')
        ->assertJsonPath('rows.0.status_karyawan', 'Aktif');
});

test('admin ai search masks restricted salary', function () {
    $admin = User::factory()->create(['role' => 5]);
    $department = Department::factory()->create(['name' => 'Finance']);
    Karyawan::factory()->create([
        'nip' => 6201,
        'nama' => 'High Salary',
        'department_id' => $department->id,
        'status_karyawan' => KaryawanStatus::Pkwt->value,
        'gaji_pokok' => 5_000_000,
    ]);
    Karyawan::factory()->create([
        'nip' => 6202,
        'nama' => 'Allowed Salary',
        'department_id' => $department->id,
        'status_karyawan' => KaryawanStatus::Pkwt->value,
        'gaji_pokok' => 4_000_000,
    ]);
    fakeGeminiPlan([
        'select' => ['nip', 'nama', 'gaji_pokok'],
        'filters' => [[
            'field' => 'department_name',
            'operator' => '=',
            'value' => 'Finance',
        ]],
        'sorts' => [['field' => 'nip', 'direction' => 'asc']],
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.employees.ai-search.search'), [
            'prompt' => 'Tampilkan gaji karyawan Finance',
        ])
        ->assertOk()
        ->assertJsonPath('rows.0.gaji_pokok', 'Disembunyikan')
        ->assertJsonPath('rows.1.gaji_pokok', '4.000.000')
        ->assertJsonPath('query', null);
});

test('admin ai search rejects restricted salary filters', function () {
    $admin = User::factory()->create(['role' => 5]);
    fakeGeminiPlan([
        'select' => ['nip', 'nama'],
        'filters' => [[
            'field' => 'gaji_pokok',
            'operator' => '>',
            'value' => 4_500_000,
        ]],
        'sorts' => [],
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.employees.ai-search.search'), [
            'prompt' => 'Karyawan gaji di atas 4,5 juta',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('prompt');
});

test('admin ai search export masks restricted salary cells', function () {
    $admin = User::factory()->create(['role' => 5]);
    Karyawan::factory()->create([
        'nip' => 6251,
        'nama' => 'Export Restricted Salary',
        'status_karyawan' => KaryawanStatus::Pkwt->value,
        'gaji_pokok' => 6_000_000,
    ]);
    fakeGeminiPlan([
        'select' => ['nip', 'nama', 'gaji_pokok'],
        'filters' => [[
            'field' => 'nip',
            'operator' => '=',
            'value' => 6251,
        ]],
        'sorts' => [],
    ]);
    $search = $this->actingAs($admin)->postJson(
        route('admin.employees.ai-search.search'),
        ['prompt' => 'Export karyawan 6251'],
    )->assertOk();
    $export = $this->actingAs($admin)->get(route('admin.employees.ai-search.export', [
        'query_token' => $search->json('query_token'),
    ]));

    $export->assertDownload();
    $archive = new ZipArchive;
    $archive->open($export->baseResponse->getFile()->getPathname());
    $sheet = $archive->getFromName('xl/worksheets/sheet1.xml');
    $archive->close();

    expect($sheet)->toContain('Disembunyikan')
        ->not->toContain('6000000');
});

test('attendance ai search uses attendance relations', function () {
    $admin = User::factory()->create(['role' => 5]);
    $employee = Karyawan::factory()->create([
        'nip' => 6301,
        'nama' => 'Attendance Ai Employee',
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);
    AttendanceRecord::factory()->for($employee)->create([
        'attendance_date' => '2026-11-29',
        'status' => 'present',
        'requires_review' => true,
    ]);
    fakeGeminiPlan([
        'select' => [
            'attendance_date',
            'employee_nip',
            'employee_name',
            'status',
            'requires_review',
        ],
        'filters' => [[
            'field' => 'requires_review',
            'operator' => '=',
            'value' => true,
        ]],
        'sorts' => [['field' => 'attendance_date', 'direction' => 'desc']],
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.attendance.ai-search.search'), [
            'prompt' => 'Attendance yang perlu review',
        ])
        ->assertOk()
        ->assertJsonPath('rows.0.employee_nip', '6301')
        ->assertJsonPath('rows.0.employee_name', 'Attendance Ai Employee')
        ->assertJsonPath('rows.0.status', 'Hadir')
        ->assertJsonPath('rows.0.requires_review', 'Ya')
        ->assertJsonPath('query', null);
});

test('attendance ai search maps displayed status labels to database status values', function () {
    $admin = User::factory()->create(['role' => 5]);
    $employee = Karyawan::factory()->create([
        'nip' => 6311,
        'nama' => 'Attendance Status Employee',
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);
    AttendanceRecord::factory()->for($employee)->create([
        'attendance_date' => '2026-12-01',
        'status' => 'present',
        'shift' => 'pagi',
    ]);
    fakeGeminiPlan([
        'select' => ['attendance_date', 'status', 'employee_nip', 'employee_name'],
        'filters' => [
            [
                'field' => 'attendance_date',
                'operator' => '=',
                'value' => '2026-12-01',
            ],
            [
                'field' => 'status',
                'operator' => '=',
                'value' => 'Hadir',
            ],
        ],
        'sorts' => [['field' => 'employee_name', 'direction' => 'asc']],
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.attendance.ai-search.search'), [
            'prompt' => 'Tampilkan attendance tanggal 1 Desember 2026 dengan status Hadir',
        ])
        ->assertOk()
        ->assertJsonPath('rows.0.employee_nip', '6311')
        ->assertJsonPath('rows.0.status', 'Hadir')
        ->assertJsonPath('plan.filters.1.value', 'present');
});

test('attendance ai search maps shift pagi to the stored day shift', function () {
    $admin = User::factory()->create(['role' => 5]);
    $employee = Karyawan::factory()->create([
        'nip' => 6321,
        'nama' => 'Day Shift Employee',
        'status_karyawan' => KaryawanStatus::Pkwt->value,
    ]);
    AttendanceRecord::factory()->for($employee)->create([
        'attendance_date' => '2026-12-01',
        'status' => 'present',
        'shift' => 'day',
    ]);
    fakeGeminiPlan([
        'select' => ['attendance_date', 'employee_nip', 'employee_name', 'shift'],
        'filters' => [
            [
                'field' => 'attendance_date',
                'operator' => '=',
                'value' => '2026-12-01',
            ],
            [
                'field' => 'shift',
                'operator' => 'like',
                'value' => 'pagi',
            ],
        ],
        'sorts' => [],
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.attendance.ai-search.search'), [
            'prompt' => 'Tampilkan shift pagi',
            'attendance_date' => '2026-12-01',
        ])
        ->assertOk()
        ->assertJsonPath('rows.0.employee_nip', '6321')
        ->assertJsonPath('rows.0.shift', 'Shift pagi')
        ->assertJsonPath('plan.filters.1.value', '%day%');
});

test('attendance ai planner explains schedule and punch terminology to gemini', function () {
    Http::preventStrayRequests();
    $admin = User::factory()->create(['role' => 5]);
    fakeGeminiPlan([
        'select' => ['attendance_date', 'first_in', 'second_out'],
        'filters' => [],
        'sorts' => [],
    ]);

    $this->actingAs($admin)
        ->postJson(route('admin.attendance.ai-search.search'), [
            'prompt' => 'Tampilkan jam masuk dan jam pulang',
        ])
        ->assertOk();

    Http::assertSent(function ($request): bool {
        $prompt = data_get($request->data(), 'contents.0.parts.0.text');

        return is_string($prompt)
            && str_contains($prompt, 'first_in = jam masuk kerja.')
            && str_contains($prompt, 'second_out = jam pulang kerja reguler.')
            && str_contains($prompt, 'first_out = jam keluar kerja menuju istirahat')
            && str_contains($prompt, 'expected_check_in dan expected_check_out adalah jadwal');
    });
});
