<?php

namespace App\Support\Attendance;

use Carbon\CarbonImmutable;

class AttendanceTimeCalculator
{
    private const SaturdayNightDoubleOvertimeMultiplier = 2.0;

    private const SaturdayNightSingleOvertimeMultiplier = 1.0;

    public function __construct(
        private ?AttendancePolicySettings $policySettings = null,
        private ?AttendanceBreakRuleMatcher $breakRuleMatcher = null,
    ) {}

    /**
     * @param  list<array{raw_value: string, punched_at: CarbonImmutable, is_next_day: bool, sequence: int}>  $punches
     * @return array{
     *     worked_hours: float,
     *     overtime_hours: float,
     *     holiday_worked_hours: float,
     *     holiday_overtime_hours: float,
     *     night_shift_allowance: float,
     *     requires_review: bool,
     *     is_half_day: bool,
     *     notes: list<string>
     * }
     */
    public function calculate(AttendanceSchedule $schedule, array $punches): array
    {
        $firstIn = $punches[0]['punched_at'] ?? null;
        $firstOut = $punches[1]['punched_at'] ?? null;
        $secondIn = $punches[2]['punched_at'] ?? null;
        $secondOut = $punches[3]['punched_at'] ?? null;
        $overtimeIn = $punches[4]['punched_at'] ?? null;
        $overtimeOut = $punches[5]['punched_at'] ?? null;
        $notes = [];
        $requiresReview = false;

        if ($firstIn === null) {
            return $this->emptyResult();
        }

        $completenessIssues = $this->punchCompletenessIssues($punches, $schedule->profile);
        $requiresReview = $completenessIssues !== [];

        if (
            $schedule->profile !== 'security'
            && $firstIn !== null
            && $firstOut !== null
            && $secondIn === null
            && $secondOut === null
            && $overtimeIn === null
            && $overtimeOut === null
        ) {
            $workedHours = $this->floorToHalfHour(
                $this->hoursBetween($firstIn, $firstOut),
            );
            $notes = [
                ...$notes,
                ...$completenessIssues,
                'Punch berhenti pada jam istirahat; jam kerja dihitung sampai first out dan record masuk review.',
            ];

            if ($schedule->isHolidayPay) {
                return [
                    'worked_hours' => 0.0,
                    'overtime_hours' => 0.0,
                    'holiday_worked_hours' => (float) ($workedHours * 2),
                    'holiday_overtime_hours' => 0.0,
                    'night_shift_allowance' => 0.0,
                    'requires_review' => true,
                    'is_half_day' => false,
                    'notes' => $notes,
                ];
            }

            return [
                'worked_hours' => $workedHours,
                'overtime_hours' => 0.0,
                'holiday_worked_hours' => 0.0,
                'holiday_overtime_hours' => 0.0,
                'night_shift_allowance' => 0.0,
                'requires_review' => true,
                'is_half_day' => false,
                'notes' => $notes,
            ];
        }

        if (
            $schedule->profile !== 'security'
            && ! isset($punches[3])
            && ! isset($punches[5])
        ) {
            return $this->emptyResult(
                $requiresReview,
                $completenessIssues,
            );
        }

        $notes = [...$notes, ...$completenessIssues];
        $isHalfDay = $this->isHalfDay(
            $schedule,
            $firstIn,
            $firstOut,
            $secondIn,
            $secondOut,
            $overtimeIn,
            $overtimeOut,
        );

        if ($isHalfDay) {
            $actualHours = $this->hoursBetween($firstIn, $secondOut);
            $workedHours = min(
                $schedule->standardWorkHours / 2,
                max(0.0, $actualHours),
            );
            $overtimeHours = 0.0;
            $notes[] = 'Kerja setengah hari: jam kerja dihitung dari selisih punch masuk dan keluar, maksimal setengah jam kerja reguler, tanpa potongan keterlambatan.';
        } elseif ($schedule->profile === 'security') {
            [$workedHours, $overtimeHours] = $this->securityHours(
                $schedule,
                $firstIn,
                $firstOut,
                $secondOut,
                $overtimeOut,
                $notes,
                $requiresReview,
            );
        } elseif ($schedule->profile === 'qc_aging') {
            [$workedHours, $overtimeHours] = $this->qcAgingHours(
                $schedule,
                $firstIn,
                $secondOut,
                $overtimeIn,
                $overtimeOut,
                $notes,
                $requiresReview,
            );
        } else {
            if ($firstOut === null || $secondIn === null) {
                $notes[] = 'Punch istirahat tidak ditemukan; jam kerja memakai batas maksimal dan record masuk review.';
            }

            $workedHours = $schedule->standardWorkHours;
            $notes[] = 'Jam kerja reguler memakai batas maksimal '
                .$schedule->standardWorkHours
                .' jam sebelum potongan keterlambatan atau pulang awal.';

            $overtimeHours = $this->overtimeHours(
                $schedule,
                $secondOut,
                $overtimeIn,
                $overtimeOut,
                $notes,
                $requiresReview,
            );
        }

        $nightShiftAllowance = $this->nightShiftAllowance(
            $schedule,
            $firstOut,
            $secondOut,
            $overtimeOut,
            $workedHours,
            $notes,
        );

        if ($nightShiftAllowance > 0) {
            $notes[] = 'Shift malam: tambahan allowance 1 jam lembur.';
        }

        if ($schedule->isHolidayPay) {
            $notes[] = $schedule->holidayName
                ? "Kerja pada libur {$schedule->holidayName}; jam kerja dan lembur dikali 2."
                : 'Kerja pada hari Minggu; jam kerja dan lembur dikali 2.';

            return [
                'worked_hours' => 0.0,
                'overtime_hours' => 0.0,
                'holiday_worked_hours' => (float) ($workedHours * 2),
                'holiday_overtime_hours' => (float) ($overtimeHours * 2),
                'night_shift_allowance' => $nightShiftAllowance,
                'requires_review' => $requiresReview,
                'is_half_day' => $isHalfDay,
                'notes' => $notes,
            ];
        }

        return [
            'worked_hours' => $workedHours,
            'overtime_hours' => $overtimeHours,
            'holiday_worked_hours' => 0.0,
            'holiday_overtime_hours' => 0.0,
            'night_shift_allowance' => $nightShiftAllowance,
            'requires_review' => $requiresReview,
            'is_half_day' => $isHalfDay,
            'notes' => $notes,
        ];
    }

    private function isHalfDay(
        AttendanceSchedule $schedule,
        CarbonImmutable $firstIn,
        ?CarbonImmutable $firstOut,
        ?CarbonImmutable $secondIn,
        ?CarbonImmutable $secondOut,
        ?CarbonImmutable $overtimeIn,
        ?CarbonImmutable $overtimeOut,
    ): bool {
        if (
            $schedule->profile !== 'general'
            || $firstOut !== null
            || $secondIn !== null
            || $secondOut === null
            || $overtimeIn !== null
            || $overtimeOut !== null
        ) {
            return false;
        }

        $halfDayCutoff = $schedule->expectedCheckIn->addHours(
            ($schedule->standardWorkHours / 2) + $schedule->breakHours,
        );

        return $secondOut->lessThanOrEqualTo($halfDayCutoff)
            && $secondOut->greaterThan($firstIn);
    }

    /**
     * @param  array<int, array{raw_value: string, punched_at: CarbonImmutable, is_next_day: bool, sequence: int}|null>  $punches
     */
    public function hasCompleteEntryAndExit(array $punches, ?string $profile = null): bool
    {
        return $this->punchCompletenessIssues($punches, $profile) === [];
    }

    /**
     * @param  array<int, array{raw_value: string, punched_at: CarbonImmutable, is_next_day: bool, sequence: int}|null>  $punches
     * @return list<string>
     */
    public function punchCompletenessIssues(array $punches, ?string $profile = null): array
    {
        $issues = [];
        $overtimeInMissing = ! isset($punches[4]);
        $overtimeOutMissing = ! isset($punches[5]);

        if (! isset($punches[0])) {
            $issues[] = 'Punch masuk belum tersedia.';
        }

        if ($profile === 'security') {
            if (
                ! isset($punches[1])
                && ! isset($punches[3])
                && ! isset($punches[5])
            ) {
                $issues[] = 'Punch keluar Security belum tersedia.';
            }
        } else {
            if (! isset($punches[1])) {
                $issues[] = 'Punch keluar istirahat (first out) belum tersedia.';
            }

            if (! isset($punches[2])) {
                $issues[] = 'Punch masuk istirahat (second in) belum tersedia.';
            }

            if (! isset($punches[3])) {
                $issues[] = 'Punch keluar reguler (second out) belum tersedia.';
            }
        }

        if ($overtimeInMissing !== $overtimeOutMissing) {
            $issues[] = 'Pasangan masuk dan keluar lembur tidak lengkap.';
        }

        return $issues;
    }

    public function expectedBreakReturnTime(
        AttendanceSchedule $schedule,
        ?CarbonImmutable $firstOut,
    ): ?CarbonImmutable {
        if ($firstOut === null) {
            return null;
        }

        $matchedBreak = $this->matchingBreakRule($schedule, $firstOut);

        if ($matchedBreak !== null) {
            return $matchedBreak['in'];
        }

        if ($schedule->breakWindowEnd === null) {
            return null;
        }

        $returnTime = $firstOut->startOfDay()
            ->setTimeFromTimeString($schedule->breakWindowEnd);

        return $returnTime->lessThanOrEqualTo($firstOut)
            ? $returnTime->addDay()
            : $returnTime;
    }

    /**
     * @return array{sequence: int, out: CarbonImmutable, in: CarbonImmutable}|null
     */
    public function matchingBreakRule(
        AttendanceSchedule $schedule,
        ?CarbonImmutable $firstOut,
        ?CarbonImmutable $secondIn = null,
    ): ?array {
        return ($this->breakRuleMatcher ??= new AttendanceBreakRuleMatcher)
            ->match($schedule, $firstOut, $secondIn);
    }

    /**
     * @param  array{
     *     worked_hours: float,
     *     overtime_hours: float,
     *     holiday_worked_hours: float,
     *     holiday_overtime_hours: float,
     *     night_shift_allowance: float,
     *     requires_review: bool,
     *     is_half_day: bool,
     *     notes: list<string>
     * }  $summary
     * @return array{
     *     worked_hours: float,
     *     overtime_hours: float,
     *     holiday_worked_hours: float,
     *     holiday_overtime_hours: float,
     *     night_shift_allowance: float,
     *     requires_review: bool,
     *     is_half_day: bool,
     *     notes: list<string>
     * }
     */
    public function deductWorkHours(array $summary, int $penaltyHours): array
    {
        if ($penaltyHours <= 0) {
            return $summary;
        }

        if ($summary['holiday_worked_hours'] > 0) {
            $summary['holiday_worked_hours'] = max(
                0.0,
                $summary['holiday_worked_hours'] - ($penaltyHours * 2),
            );
        } else {
            $summary['worked_hours'] = max(
                0.0,
                $summary['worked_hours'] - $penaltyHours,
            );
        }

        return $summary;
    }

    /**
     * @param  list<string>  $notes
     * @return array{0: float, 1: float}
     */
    private function securityHours(
        AttendanceSchedule $schedule,
        CarbonImmutable $firstIn,
        ?CarbonImmutable $firstOut,
        ?CarbonImmutable $secondOut,
        ?CarbonImmutable $overtimeOut,
        array &$notes,
        bool &$requiresReview,
    ): array {
        $regularStart = $this->maximum($firstIn, $schedule->expectedCheckIn);
        $lastOut = $this->latestPunch($firstOut, $secondOut, $overtimeOut);

        if ($lastOut === null) {
            $notes[] = 'Punch keluar Security tidak ditemukan.';
            $requiresReview = true;

            return [0.0, 0.0];
        }

        $workedHours = $schedule->standardWorkHours;
        $notes[] = 'Security: jam kerja reguler memakai batas maksimal '
            .$schedule->standardWorkHours
            .' jam.';

        $overtimeStart = $this->maximum(
            $regularStart,
            $schedule->expectedCheckOut,
        );
        $isSaturdayNight = $schedule->shift === 'night'
            && $schedule->expectedCheckIn->isSaturday();
        $overtimeHours = $isSaturdayNight
            ? $this->saturdayNightOvertimeHours(
                $schedule,
                $overtimeStart,
                $lastOut,
                $notes,
            )
            : $this->floorToHalfHour(
                $this->hoursBetween($overtimeStart, $lastOut),
            );

        if (! $isSaturdayNight) {
            $notes[] = 'Security: jam reguler mengikuti batas shift dan kelebihan setelah jadwal pulang dihitung lembur.';
        }

        return [$workedHours, $overtimeHours];
    }

    /**
     * @param  list<string>  $notes
     */
    private function saturdayNightOvertimeHours(
        AttendanceSchedule $schedule,
        CarbonImmutable $overtimeStart,
        CarbonImmutable $lastOut,
        array &$notes,
    ): float {
        $doubleRateEndsAt = $schedule->expectedCheckOut->setTime(5, 0);
        $doubleRateHours = $this->floorToHalfHour(
            $this->hoursBetween(
                $overtimeStart,
                $this->minimum($lastOut, $doubleRateEndsAt),
            ),
        );
        $singleRateHours = $this->floorToHalfHour(
            $this->hoursBetween(
                $this->maximum($overtimeStart, $doubleRateEndsAt),
                $lastOut,
            ),
        );
        $notes[] = 'Security Sabtu malam: lembur pukul 00:00-05:00 dikali 2, setelah 05:00 dikali 1.';

        return ($doubleRateHours * self::SaturdayNightDoubleOvertimeMultiplier)
            + ($singleRateHours * self::SaturdayNightSingleOvertimeMultiplier);
    }

    private function latestPunch(?CarbonImmutable ...$punches): ?CarbonImmutable
    {
        $latest = null;

        foreach ($punches as $punch) {
            if ($punch !== null && ($latest === null || $punch->greaterThan($latest))) {
                $latest = $punch;
            }
        }

        return $latest;
    }

    /**
     * @param  list<string>  $notes
     */
    private function overtimeHours(
        AttendanceSchedule $schedule,
        ?CarbonImmutable $secondOut,
        ?CarbonImmutable $overtimeIn,
        ?CarbonImmutable $overtimeOut,
        array &$notes,
        bool &$requiresReview,
    ): float {
        $overtimeHours = 0.0;
        $overtimeBoundary = $this->maximum(
            $schedule->expectedCheckOut,
            $schedule->expectedOvertimeStart ?? $schedule->expectedCheckOut,
        );

        if ($overtimeOut !== null) {
            $overtimeStart = $this->roundOvertimeStart(
                $this->maximum(
                    $overtimeIn ?? $overtimeBoundary,
                    $overtimeBoundary,
                ),
            );
            $overtimeHours += $this->floorToHalfHour(
                $this->hoursBetween($overtimeStart, $overtimeOut),
            );
        } elseif ($overtimeIn !== null) {
            $notes[] = 'Punch masuk lembur ditemukan tanpa punch keluar lembur.';
            $requiresReview = true;
        }

        if ($secondOut !== null && $secondOut->greaterThan($overtimeBoundary)) {
            $overtimeHours += $this->floorToHalfHour(
                $this->hoursBetween($overtimeBoundary, $secondOut),
            );
            $notes[] = 'Checkout kedua melewati jam kerja; kelebihan waktu dihitung sebagai lembur.';
        }

        return $overtimeHours;
    }

    /**
     * @param  list<string>  $notes
     * @return array{0: float, 1: float}
     */
    private function qcAgingHours(
        AttendanceSchedule $schedule,
        CarbonImmutable $firstIn,
        ?CarbonImmutable $secondOut,
        ?CarbonImmutable $overtimeIn,
        ?CarbonImmutable $overtimeOut,
        array &$notes,
        bool &$requiresReview,
    ): array {
        $hasOvertimePair = $overtimeIn !== null && $overtimeOut !== null;
        $incompleteOvertimePair = ($overtimeIn === null) !== ($overtimeOut === null);
        $latestOut = $hasOvertimePair
            ? $overtimeOut
            : $this->latestPunch($secondOut, $overtimeOut);

        if ($incompleteOvertimePair) {
            $notes[] = 'Pasangan masuk dan keluar lembur QC Aging tidak lengkap.';
            $requiresReview = true;
        }

        if ($latestOut === null) {
            return [$schedule->standardWorkHours, 0.0];
        }

        if ($schedule->expectedCheckIn->isSaturday()) {
            $overtimeHours = $this->floorToHalfHour(
                $this->hoursBetween($schedule->expectedCheckOut, $latestOut),
            );
            $notes[] = 'QC Aging Sabtu: lembur dihitung mulai '
                .$schedule->expectedCheckOut->format('H:i').'.';

            return [$schedule->standardWorkHours, $overtimeHours];
        }

        $bandStartsAt = $schedule->expectedCheckIn->startOfDay()->setTime(16, 0);
        $bandEndsAt = $bandStartsAt->setTime(16, 30);
        $isSecondOutBand = $schedule->shift === 'day'
            && $secondOut !== null
            && $secondOut->greaterThanOrEqualTo($bandStartsAt)
            && $secondOut->lessThan($bandEndsAt);

        if ($isSecondOutBand) {
            if (! $hasOvertimePair) {
                $notes[] = 'QC Aging: second out pukul 16:00-16:29 tanpa pasangan OT memakai batas jam kerja reguler.';

                return [$schedule->standardWorkHours, 0.0];
            }

            $rawOvertimeHours = $this->floorToHalfHour(
                $this->hoursBetween($overtimeIn, $overtimeOut),
            );
            $recognizedOvertimeHours = max(0.0, $rawOvertimeHours - 1.0);
            $notes[] = 'QC Aging: second out pukul 16:00-16:29, jam kerja 8 jam dan 1 jam OT dikurangkan.';

            return [$schedule->standardWorkHours, $recognizedOvertimeHours];
        }

        if ($schedule->shift === 'night') {
            $nightBandStartsAt = $schedule->expectedCheckOut->startOfDay()->setTime(4, 0);
            $nightBandEndsAt = $nightBandStartsAt->setTime(4, 30);
            $isNightSecondOutBand = $secondOut !== null
                && $secondOut->greaterThanOrEqualTo($nightBandStartsAt)
                && $secondOut->lessThan($nightBandEndsAt);

            if ($isNightSecondOutBand) {
                if (! $hasOvertimePair) {
                    $notes[] = 'QC Aging: second out pukul 04:00-04:29 tanpa pasangan OT memakai batas jam kerja reguler.';

                    return [$schedule->standardWorkHours, 0.0];
                }

                $overtimeStart = $this->roundOvertimeStart(
                    $this->maximum($overtimeIn, $schedule->expectedCheckOut),
                );
                $rawOvertimeHours = $this->floorToHalfHour(
                    $this->hoursBetween($overtimeStart, $overtimeOut),
                );

                return [$schedule->standardWorkHours, max(0.0, $rawOvertimeHours - 1.0)];
            }
        }

        if (
            $schedule->shift === 'day'
            && $secondOut !== null
            && $secondOut->lessThan($bandStartsAt)
        ) {
            $workedHours = $this->floorToHalfHour(
                max(
                    0.0,
                    $this->hoursBetween($firstIn, $secondOut) - $schedule->breakHours,
                ),
            );
            $notes[] = 'QC Aging: jam kerja dihitung sampai second out sebelum 16:00.';

            return [$workedHours, 0.0];
        }

        $overtimeStart = match (true) {
            $schedule->shift === 'day' && $hasOvertimePair => $schedule->expectedCheckOut->addHour(),
            $schedule->shift === 'night' && $hasOvertimePair => $this->roundOvertimeStart(
                $this->maximum($overtimeIn, $schedule->expectedCheckOut),
            ),
            default => $schedule->expectedCheckOut,
        };
        $notes[] = $hasOvertimePair
            ? 'QC Aging: lembur dengan pasangan OT dihitung mulai '
                .$overtimeStart->format('H:i').'.'
            : 'QC Aging: lembur tanpa pasangan OT dihitung mulai '
                .$overtimeStart->format('H:i').'.';

        $overtimeHours = $this->floorToHalfHour(
            $this->hoursBetween($overtimeStart, $latestOut),
        );

        return [$schedule->standardWorkHours, $overtimeHours];
    }

    /**
     * @param  list<string>  $notes
     */
    private function nightShiftAllowance(
        AttendanceSchedule $schedule,
        ?CarbonImmutable $firstOut,
        ?CarbonImmutable $secondOut,
        ?CarbonImmutable $overtimeOut,
        float $workedHours,
        array &$notes,
    ): float {
        if ($schedule->shift !== 'night' || $workedHours <= 0) {
            return 0.0;
        }

        if ($schedule->profile === 'security') {
            $lastOut = $secondOut ?? $firstOut;
            $securityCutoff = $schedule->expectedCheckIn->isSaturday()
                ? $schedule->expectedCheckOut
                : $schedule->expectedCheckOut->setTime(5, 0);

            if ($lastOut === null || $lastOut->lessThan($securityCutoff)) {
                $notes[] = 'Allowance shift malam tidak diberikan karena checkout sebelum batas Security.';

                return 0.0;
            }

            return 1.0;
        }

        if ($schedule->profile === 'qc_aging') {
            $lastOut = $this->latestPunch($firstOut, $secondOut, $overtimeOut);

            if ($lastOut === null || $lastOut->lessThan($schedule->expectedCheckOut)) {
                $notes[] = 'Allowance shift malam tidak diberikan karena checkout sebelum jadwal pulang.';

                return 0.0;
            }
        }

        return 1.0;
    }

    private function roundOvertimeStart(CarbonImmutable $overtimeStart): CarbonImmutable
    {
        $minutes = ($overtimeStart->hour * 60) + $overtimeStart->minute;
        $halfHourSlotStartsAt = intdiv($minutes, 30) * 30;
        $minutesAfterSlot = $minutes - $halfHourSlotStartsAt;
        $toleranceMinutes = $this->policySettings?->toleranceMinutes()
            ?? $this->fallbackToleranceMinutes();
        $roundedMinutes = $minutesAfterSlot <= $toleranceMinutes
            ? $halfHourSlotStartsAt
            : $halfHourSlotStartsAt + 30;

        return $overtimeStart->startOfDay()->addMinutes($roundedMinutes);
    }

    private function fallbackToleranceMinutes(): int
    {
        try {
            return (int) config('attendance.tolerance_minutes', 3);
        } catch (\Throwable) {
            return 3;
        }
    }

    private function hoursBetween(CarbonImmutable $start, CarbonImmutable $end): float
    {
        if ($end->lessThanOrEqualTo($start)) {
            return 0.0;
        }

        return ($end->getTimestamp() - $start->getTimestamp()) / 3600;
    }

    private function floorToHalfHour(float $hours): float
    {
        return floor(($hours + 0.000001) * 2) / 2;
    }

    private function minimum(CarbonImmutable $first, CarbonImmutable $second): CarbonImmutable
    {
        return $first->lessThan($second) ? $first : $second;
    }

    private function maximum(CarbonImmutable $first, CarbonImmutable $second): CarbonImmutable
    {
        return $first->greaterThan($second) ? $first : $second;
    }

    /**
     * @param  list<string>  $notes
     * @return array{
     *     worked_hours: float,
     *     overtime_hours: float,
     *     holiday_worked_hours: float,
     *     holiday_overtime_hours: float,
     *     night_shift_allowance: float,
     *     requires_review: bool,
     *     is_half_day: bool,
     *     notes: list<string>
     * }
     */
    private function emptyResult(bool $requiresReview = false, array $notes = []): array
    {
        return [
            'worked_hours' => 0.0,
            'overtime_hours' => 0.0,
            'holiday_worked_hours' => 0.0,
            'holiday_overtime_hours' => 0.0,
            'night_shift_allowance' => 0.0,
            'requires_review' => $requiresReview,
            'is_half_day' => false,
            'notes' => $notes,
        ];
    }
}
