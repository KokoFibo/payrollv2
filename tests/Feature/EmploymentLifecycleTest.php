<?php

use App\Enums\KaryawanStatus;
use App\Models\Karyawan;
use App\Models\KaryawanEmploymentEvent;
use App\Models\User;
use App\Support\Payroll\KaryawanEmploymentService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'payroll.company_code' => 'factory',
        'services.presensi_internal.base_url' => 'https://presensi.test/api/v1',
        'services.presensi_internal.token' => 'test-service-token',
    ]);
});

function reinstatementEmployee(array $overrides = []): Karyawan
{
    return Karyawan::factory()->create([
        'status_karyawan' => KaryawanStatus::Resigned->value,
        'tanggal_bergabung' => '2024-01-01',
        'tanggal_resigned' => '2026-11-30',
        'email' => 'old.employee@example.com',
        'nip' => 880001,
        ...$overrides,
    ]);
}

test('admin can reinstate a resigned employee and store employment history', function () {
    $admin = User::factory()->create(['role' => 6]);
    $employee = reinstatementEmployee();
    Http::preventStrayRequests();
    Http::fake([
        '*/internal/reinstatements' => Http::response([
            'resolved_nip' => 990001,
            'presensi_user_id' => 44,
            'email' => 'new.employee@example.com',
            'email_sent' => true,
        ]),
    ]);

    $this->actingAs($admin)
        ->post(route('admin.employees.reinstate', $employee), [
            'new_email' => 'new.employee@example.com',
            'target_status' => 'PKWTT',
            'active_from' => '2026-12-10',
            'reason' => 'Karyawan dipanggil kembali.',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('employment_feedback', fn (array $feedback): bool => $feedback['type'] === 'success'
            && $feedback['title'] === 'Karyawan berhasil di-reinstate'
            && str_contains($feedback['message'], 'new.employee@example.com')
            && str_contains($feedback['message'], '990001'));

    $employee->refresh();
    $event = KaryawanEmploymentEvent::query()->latest('id')->firstOrFail();

    expect($employee->status_karyawan)->toBe(KaryawanStatus::Pkwtt)
        ->and($employee->nip)->toBe(990001)
        ->and($employee->email)->toBe('new.employee@example.com')
        ->and($employee->tanggal_bergabung->toDateString())->toBe('2026-12-10')
        ->and($employee->tanggal_resigned)->toBeNull()
        ->and($event->event_type)->toBe('reinstatement')
        ->and($event->from_status)->toBe('Resigned')
        ->and($event->to_status)->toBe('PKWTT')
        ->and($event->snapshot['nip'])->toBe(880001)
        ->and($event->integration_status)->toBe('completed');

    Http::assertSent(fn ($request): bool => $request->url() === 'https://presensi.test/api/v1/internal/reinstatements'
        && $request['db_code'] === 'factory'
        && $request['nip'] === 880001
        && $request['new_email'] === 'new.employee@example.com');
});

test('blacklisted employee cannot be reinstated', function () {
    $admin = User::factory()->create(['role' => 6]);
    $employee = reinstatementEmployee([
        'status_karyawan' => KaryawanStatus::Blacklist->value,
        'tanggal_resigned' => null,
        'tanggal_blacklist' => '2026-11-30',
    ]);
    Http::preventStrayRequests();

    $this->actingAs($admin)
        ->from(route('admin.employees.show', $employee))
        ->post(route('admin.employees.reinstate', $employee), [
            'new_email' => 'new.employee@example.com',
            'target_status' => 'PKWT',
            'active_from' => '2026-12-10',
        ])
        ->assertRedirect(route('admin.employees.show', $employee))
        ->assertSessionHasErrors('status_karyawan');

    expect($employee->refresh()->status_karyawan)->toBe(KaryawanStatus::Blacklist);
});

test('payroll rolls back when presensi rejects reinstate because email failed', function () {
    $admin = User::factory()->create(['role' => 6]);
    $employee = reinstatementEmployee();
    Http::preventStrayRequests();
    Http::fake([
        '*/internal/reinstatements' => Http::response([
            'message' => 'Reinstate dibatalkan. Email gagal; perubahan dikembalikan.',
            'rolled_back' => true,
        ], 422),
    ]);

    $this->actingAs($admin)
        ->from(route('admin.employees.show', $employee))
        ->post(route('admin.employees.reinstate', $employee), [
            'new_email' => 'failed-email@example.com',
            'target_status' => 'PKWT',
            'active_from' => '2026-12-10',
        ])
        ->assertRedirect(route('admin.employees.show', $employee))
        ->assertSessionHasErrors('reinstate');

    expect($employee->refresh())
        ->status_karyawan->toBe(KaryawanStatus::Resigned)
        ->email->toBe('old.employee@example.com');
    expect(KaryawanEmploymentEvent::query()->count())->toBe(0);
});

test('missing presensi configuration is reported as a reinstate form error', function () {
    config(['services.presensi_internal.token' => '']);
    $admin = User::factory()->create(['role' => 6]);
    $employee = reinstatementEmployee();
    Http::preventStrayRequests();

    $this->actingAs($admin)
        ->from(route('admin.employees.show', $employee))
        ->post(route('admin.employees.reinstate', $employee), [
            'new_email' => 'new.employee@example.com',
            'target_status' => 'PKWT',
            'active_from' => '2026-12-10',
        ])
        ->assertRedirect(route('admin.employees.show', $employee))
        ->assertSessionHasErrors([
            'reinstate' => 'PRESENSI_INTERNAL_TOKEN belum dikonfigurasi.',
        ]);

    expect($employee->refresh()->status_karyawan)->toBe(KaryawanStatus::Resigned);
    expect(KaryawanEmploymentEvent::query()->count())->toBe(0);
});

test('admin can undo a mistaken resignation within six hours', function () {
    $admin = User::factory()->create(['role' => 5]);
    $employee = Karyawan::factory()->create([
        'status_karyawan' => KaryawanStatus::Pkwt->value,
        'tanggal_bergabung' => '2025-01-01',
        'email' => 'undo.employee@example.com',
    ]);
    $service = app(KaryawanEmploymentService::class);
    Http::preventStrayRequests();
    Http::fake([
        '*/internal/employees/deactivate' => Http::response([
            'message' => 'disabled',
            'user_found' => true,
        ]),
        '*/internal/employees/restore-status' => Http::response([
            'message' => 'restored',
            'user_found' => true,
        ]),
    ]);
    $snapshot = $service->snapshot($employee);
    $employee->update([
        'status_karyawan' => KaryawanStatus::Resigned->value,
        'tanggal_resigned' => '2026-12-01',
    ]);
    $event = $service->recordStatusChange(
        employee: $employee->refresh(),
        previousStatus: KaryawanStatus::Pkwt,
        previousJoinDate: CarbonImmutable::parse('2025-01-01'),
        previousResignedAt: null,
        previousBlacklistedAt: null,
        previousEmail: 'undo.employee@example.com',
        actor: $admin,
        snapshot: $snapshot,
    );

    Http::assertSent(fn ($request): bool => $request->url() === 'https://presensi.test/api/v1/internal/employees/deactivate'
        && $request['nip'] === $employee->nip
        && $request['operation_id'] === $event->operation_id);

    $this->actingAs($admin)
        ->post(route('admin.employees.undo-status', $employee))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($employee->refresh())
        ->status_karyawan->toBe(KaryawanStatus::Pkwt)
        ->tanggal_resigned->toBeNull();

    Http::assertSent(fn ($request): bool => $request->url() === 'https://presensi.test/api/v1/internal/employees/restore-status'
        && $request['db_code'] === 'factory'
        && $request['nip'] === $employee->nip
        && $request['operation_id'] === $event->operation_id
        && $request['status_karyawan'] === KaryawanStatus::Pkwt->value);
});

test('undo is rejected after six hours', function () {
    $admin = User::factory()->create(['role' => 5]);
    $employee = Karyawan::factory()->create([
        'status_karyawan' => KaryawanStatus::Blacklist->value,
        'tanggal_blacklist' => '2026-12-01',
    ]);
    $event = KaryawanEmploymentEvent::query()->create([
        'karyawan_id' => $employee->id,
        'operation_id' => fake()->uuid(),
        'event_type' => 'status_changed',
        'from_status' => 'PKWT',
        'to_status' => 'Blacklist',
        'previous_join_date' => '2025-01-01',
        'effective_at' => '2026-12-01',
        'changed_by' => $admin->id,
        'changed_at' => now()->subHours(7),
        'undo_deadline_at' => now()->subHour(),
    ]);

    $this->actingAs($admin)
        ->from(route('admin.employees.show', $employee))
        ->post(route('admin.employees.undo-status', $employee))
        ->assertRedirect(route('admin.employees.show', $employee))
        ->assertSessionHasErrors('undo');

    expect($event->refresh()->undone_at)->toBeNull();
});

test('undo keeps payroll status when presensi cannot restore access', function () {
    $admin = User::factory()->create(['role' => 5]);
    $employee = Karyawan::factory()->create([
        'status_karyawan' => KaryawanStatus::Resigned->value,
        'tanggal_bergabung' => '2025-01-01',
        'tanggal_resigned' => '2026-12-01',
        'email' => 'undo.employee@example.com',
    ]);
    $event = KaryawanEmploymentEvent::query()->create([
        'karyawan_id' => $employee->id,
        'operation_id' => fake()->uuid(),
        'event_type' => 'status_changed',
        'from_status' => 'PKWT',
        'to_status' => 'Resigned',
        'previous_join_date' => '2025-01-01',
        'effective_at' => '2026-12-01',
        'changed_by' => $admin->id,
        'changed_at' => now(),
        'undo_deadline_at' => now()->addHours(6),
    ]);
    Http::preventStrayRequests();
    Http::fake([
        '*/internal/employees/restore-status' => Http::response([
            'message' => 'Akun gagal dipulihkan.',
        ], 422),
    ]);

    $this->actingAs($admin)
        ->from(route('admin.employees.show', $employee))
        ->post(route('admin.employees.undo-status', $employee))
        ->assertRedirect(route('admin.employees.show', $employee))
        ->assertSessionHasErrors('undo');

    expect($employee->refresh())
        ->status_karyawan->toBe(KaryawanStatus::Resigned)
        ->tanggal_resigned->not->toBeNull();
    expect($event->refresh()->undone_at)->toBeNull();
});
