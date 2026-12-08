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
                AdminVisibilitySetting::current()->attendance_manual_hours_enabled
                ?? false
            ),
        );
    }

    public function updateEnabled(bool $enabled): void
    {
        $setting = AdminVisibilitySetting::current();
        $setting->attendance_manual_hours_enabled = $enabled;
        $setting->save();

        Cache::forget(self::CACHE_KEY);
    }
}
