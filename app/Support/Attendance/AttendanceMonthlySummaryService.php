<?php

namespace App\Support\Attendance;

use App\Models\AttendanceRecord;
use App\Models\Karyawan;
use Carbon\CarbonImmutable;

class AttendanceMonthlySummaryService
{
    /**
     * @return array<string, mixed>
     */
    public function build(Karyawan $karyawan, CarbonImmutable $attendanceDate): array
    {
        $month = $attendanceDate->startOfMonth();
        $records = AttendanceRecord::query()
            ->where('karyawan_id', $karyawan->id)
            ->whereBetween('attendance_date', [
                $month->toDateString(),
                $month->endOfMonth()->toDateString(),
            ])
            ->orderBy('attendance_date')
            ->orderBy('id')
            ->get();
        $halfDayMinutes = 8 * 60;
        $halfDayRecords = $records->filter(function (AttendanceRecord $record) use ($halfDayMinutes): bool {
            $baseMinutes = (int) round($this->baseWorkedHours($record) * 60)
                + ((int) ($record->late_penalty_hours ?? 0) * 60);

            return $baseMinutes > 0 && $baseMinutes < $halfDayMinutes;
        });

        return [
            'employee' => [
                'id' => $karyawan->id,
                'nip' => $karyawan->nip,
                'name' => $karyawan->nama,
                'company' => $karyawan->company?->name ?? 'Tanpa Company',
            ],
            'period' => [
                'value' => $month->format('Y-m'),
                'label' => $month->locale('id')->translatedFormat('F Y'),
            ],
            'summary' => [
                'worked_hours' => round((float) $records->sum('worked_hours'), 1),
                'overtime_hours' => round((float) $records->sum('overtime_hours'), 1),
                'holiday_worked_hours' => round((float) $records->sum('holiday_worked_hours'), 1),
                'holiday_overtime_hours' => round((float) $records->sum('holiday_overtime_hours'), 1),
                'late_minutes' => (int) $records->sum('late_minutes'),
                'late_count' => $records->filter(
                    fn (AttendanceRecord $record): bool => $record->late_minutes > 0,
                )->count(),
                'late_penalty_hours' => (int) $records->sum(
                    fn (AttendanceRecord $record): int => (int) ($record->late_penalty_hours ?? 0),
                ),
                'night_shift_allowance' => round((float) $records->sum('night_shift_allowance'), 1),
                'worked_days' => round((float) $records->sum('worked_days'), 1),
                'half_day_count' => $halfDayRecords->count(),
                'record_count' => $records->count(),
            ],
            'records' => $records->map(function (AttendanceRecord $record): array {
                $baseHours = $this->baseWorkedHours($record);

                return [
                    'id' => $record->id,
                    'attendance_date' => $record->attendance_date->toDateString(),
                    'status' => $record->status,
                    'shift' => $record->shift,
                    'schedule_profile' => $record->schedule_profile,
                    'first_in' => $this->shortTime($record->first_in),
                    'first_out' => $this->shortTime($record->first_out),
                    'second_in' => $this->shortTime($record->second_in),
                    'second_out' => $this->shortTime($record->second_out),
                    'worked_hours' => (float) $record->worked_hours,
                    'overtime_hours' => (float) $record->overtime_hours,
                    'holiday_worked_hours' => (float) $record->holiday_worked_hours,
                    'holiday_overtime_hours' => (float) $record->holiday_overtime_hours,
                    'late_minutes' => (int) $record->late_minutes,
                    'late_penalty_hours' => (int) ($record->late_penalty_hours ?? 0),
                    'base_hours_before_penalty' => round(
                        $baseHours + (int) ($record->late_penalty_hours ?? 0),
                        1,
                    ),
                    'night_shift_allowance' => (float) $record->night_shift_allowance,
                    'worked_days' => (float) $record->worked_days,
                    'requires_review' => (bool) $record->requires_review,
                ];
            })->all(),
        ];
    }

    private function baseWorkedHours(AttendanceRecord $record): float
    {
        return $record->holiday_worked_hours > 0
            ? (float) $record->holiday_worked_hours / 2
            : (float) $record->worked_hours;
    }

    private function shortTime(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }
}
