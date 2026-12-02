<?php

use App\Models\NationalHoliday;
use Database\Seeders\NationalHolidaySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('national holiday seeder loads official indonesian calendars idempotently', function () {
    $this->seed(NationalHolidaySeeder::class);
    $this->seed(NationalHolidaySeeder::class);

    $holidays = NationalHoliday::query()->get();

    expect($holidays)->toHaveCount(33)
        ->and($holidays->where('year', 2026)->sum('total_days'))->toBe(17)
        ->and($holidays->where('year', 2027)->sum('total_days'))->toBe(18)
        ->and($holidays->every(
            fn (NationalHoliday $holiday): bool => $holiday->country_code === 'ID'
                && filled($holiday->source)
                && filled($holiday->source_url),
        ))->toBeTrue();
});
