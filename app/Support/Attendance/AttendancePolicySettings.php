<?php

namespace App\Support\Attendance;

use App\Models\AdminVisibilitySetting;
use Illuminate\Support\Facades\Cache;

class AttendancePolicySettings
{
    public const DEFAULT_TOLERANCE_MINUTES = 3;

    public const CACHE_KEY = 'attendance_tolerance_minutes';

    public function toleranceMinutes(): int
    {
        return Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes(10),
            fn (): int => (int) (
                AdminVisibilitySetting::current()->attendance_tolerance_minutes
                ?? config('attendance.tolerance_minutes')
            ),
        );
    }

    public function updateToleranceMinutes(int $minutes): void
    {
        $setting = AdminVisibilitySetting::current();
        $setting->attendance_tolerance_minutes = $minutes;
        $setting->save();

        Cache::forget(self::CACHE_KEY);
    }
}
