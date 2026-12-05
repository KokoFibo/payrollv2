<?php

namespace App\Support\Attendance;

use App\Models\AdminVisibilitySetting;
use Illuminate\Support\Facades\Cache;

class AttendanceManualHoursSettings
{
    public const CACHE_KEY = 'attendance_manual_hours_enabled';

    public function enabled(): bool
    {
        return Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes(10),
            fn (): bool => (bool) (
                AdminVisibilitySetting::query()->value('attendance_manual_hours_enabled')
                ?? false
            ),
        );
    }

    public function updateEnabled(bool $enabled): void
    {
        AdminVisibilitySetting::query()->updateOrCreate(
            ['id' => 1],
            ['attendance_manual_hours_enabled' => $enabled],
        );

        Cache::forget(self::CACHE_KEY);
    }
}
