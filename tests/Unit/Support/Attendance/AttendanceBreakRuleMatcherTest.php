<?php

use App\Support\Attendance\AttendanceBreakRuleMatcher;
use App\Support\Attendance\AttendanceSchedule;
use Carbon\CarbonImmutable;

it('matches the closest break shift using first out and second in', function () {
    $schedule = new AttendanceSchedule(
        profile: 'general',
        profileLabel: 'Produksi / Umum',
        shift: 'day',
        expectedCheckIn: CarbonImmutable::parse('2026-11-19 08:00:00'),
        expectedCheckOut: CarbonImmutable::parse('2026-11-19 17:00:00'),
        standardWorkHours: 8,
        isHolidayPay: false,
        holidayName: null,
        expectedPunchCount: 4,
        requiresReview: false,
        breakRules: [
            ['out' => '11:00', 'in' => '12:00'],
            ['out' => '11:30', 'in' => '12:30'],
            ['out' => '12:00', 'in' => '13:00'],
        ],
    );

    $matched = (new AttendanceBreakRuleMatcher)->match(
        $schedule,
        CarbonImmutable::parse('2026-11-19 11:45:00'),
        CarbonImmutable::parse('2026-11-19 12:20:00'),
    );

    expect($matched['sequence'])->toBe(2)
        ->and($matched['out']->format('H:i'))->toBe('11:30')
        ->and($matched['in']->format('H:i'))->toBe('12:30');
});

it('matches a night break shift across midnight', function () {
    $schedule = new AttendanceSchedule(
        profile: 'general',
        profileLabel: 'Produksi / Umum',
        shift: 'night',
        expectedCheckIn: CarbonImmutable::parse('2026-11-23 20:00:00'),
        expectedCheckOut: CarbonImmutable::parse('2026-11-24 05:00:00'),
        standardWorkHours: 8,
        isHolidayPay: false,
        holidayName: null,
        expectedPunchCount: 4,
        requiresReview: false,
        breakRules: [
            ['out' => '23:00', 'in' => '00:00'],
            ['out' => '23:30', 'in' => '00:30'],
            ['out' => '00:00', 'in' => '01:00'],
        ],
    );

    $matched = (new AttendanceBreakRuleMatcher)->match(
        $schedule,
        CarbonImmutable::parse('2026-11-23 23:05:00'),
        CarbonImmutable::parse('2026-11-24 00:05:00'),
    );

    expect($matched['sequence'])->toBe(1)
        ->and($matched['out']->format('Y-m-d H:i'))->toBe('2026-11-23 23:00')
        ->and($matched['in']->format('Y-m-d H:i'))->toBe('2026-11-24 00:00');
});
