<?php

use App\Models\Department;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\RegularWorkSchedule;
use App\Models\User;
use App\Support\Attendance\AttendanceScheduleResolver;
use App\Support\Attendance\RegularWorkScheduleResolver;
use App\Support\Attendance\SpecialWorkScheduleResolver;
use Carbon\CarbonImmutable;

test('developer stores a regular schedule with three break shifts', function () {
    $developer = User::factory()->create(['role' => 8]);

    $this->actingAs($developer)
        ->post(route('admin.developer-settings.regular-work-schedules.store'), [
            'name' => 'Reguler Produksi Baru',
            'company_id' => null,
            'directorate_id' => null,
            'department_id' => null,
            'starts_on' => '2026-11-18',
            'ends_on' => null,
            'schedule_profile' => 'general',
            'day_type' => 'sunday_thursday',
            'shift' => 'day',
            'check_in' => '09:00',
            'check_out' => '18:00',
            'check_out_day_offset' => 0,
            'standard_work_hours' => 8,
            'expected_punch_count' => 4,
            'overtime_starts_at' => '18:00',
            'overtime_ends_at' => '20:00',
            'breaks' => [
                ['break_out' => '11:00', 'break_in' => '12:00'],
                ['break_out' => '11:30', 'break_in' => '12:30'],
                ['break_out' => '12:00', 'break_in' => '13:00'],
            ],
            'notes' => 'Jadwal reguler baru.',
        ])
        ->assertRedirect();

    $schedule = RegularWorkSchedule::query()
        ->where('name', 'Reguler Produksi Baru')
        ->firstOrFail();

    expect($schedule->breaks)->toHaveCount(3)
        ->and($schedule->breaks->pluck('break_out')->all())
        ->toBe(['11:00:00', '11:30:00', '12:00:00']);
});

test('attendance resolver uses the latest active regular schedule and its break shifts', function () {
    $department = Department::factory()->create(['name' => 'Production']);
    $position = Jabatan::factory()->create(['name' => 'General Worker']);
    $employee = Karyawan::factory()->create([
        'department_id' => $department->id,
        'jabatan_id' => $position->id,
    ]);
    $schedule = RegularWorkSchedule::factory()->create([
        'name' => 'Reguler Aktif',
        'starts_on' => '2026-11-18',
        'ends_on' => null,
        'schedule_profile' => 'general',
        'day_type' => 'sunday_thursday',
        'shift' => 'day',
        'check_in' => '09:00:00',
        'check_out' => '18:00:00',
        'overtime_starts_at' => '18:30:00',
    ]);
    $schedule->breaks()->createMany([
        ['sequence' => 1, 'break_out' => '11:00', 'break_in' => '12:00'],
        ['sequence' => 2, 'break_out' => '11:30', 'break_in' => '12:30'],
        ['sequence' => 3, 'break_out' => '12:00', 'break_in' => '13:00'],
    ]);
    $resolver = new AttendanceScheduleResolver(
        new SpecialWorkScheduleResolver,
        regularWorkScheduleResolver: new RegularWorkScheduleResolver,
    );

    $resolved = $resolver->resolve(
        $employee,
        CarbonImmutable::parse('2026-11-19'),
        CarbonImmutable::parse('2026-11-19 08:55:00'),
    );

    expect($resolved)
        ->expectedCheckIn->format('H:i')->toBe('09:00')
        ->expectedCheckOut->format('H:i')->toBe('18:00')
        ->expectedOvertimeStart?->format('H:i')->toBe('18:30')
        ->breakRules->toHaveCount(3);
});
