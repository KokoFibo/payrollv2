<?php

namespace App\Support\Attendance;

use Carbon\CarbonImmutable;

class AttendanceBreakRuleMatcher
{
    /**
     * @return array{sequence: int, out: CarbonImmutable, in: CarbonImmutable}|null
     */
    public function match(
        AttendanceSchedule $schedule,
        ?CarbonImmutable $firstOut,
        ?CarbonImmutable $secondIn = null,
    ): ?array {
        if ($firstOut === null || $schedule->breakRules === []) {
            return null;
        }

        $bestMatch = null;
        $bestTotalDistance = null;
        $bestOutDistance = null;
        $bestInDistance = null;

        foreach (array_values($schedule->breakRules) as $index => $rule) {
            if (! is_array($rule) || ! isset($rule['out'], $rule['in'])) {
                continue;
            }

            $expectedOut = $this->expectedOut($schedule, $rule);
            $expectedIn = $this->expectedIn($rule, $expectedOut);
            $outDistance = abs($firstOut->getTimestamp() - $expectedOut->getTimestamp());
            $inDistance = $secondIn === null
                ? $outDistance
                : abs($secondIn->getTimestamp() - $expectedIn->getTimestamp());
            $totalDistance = $outDistance + $inDistance;

            if (
                $bestTotalDistance === null
                || $totalDistance < $bestTotalDistance
                || (
                    $totalDistance === $bestTotalDistance
                    && ($bestOutDistance === null || $outDistance < $bestOutDistance)
                )
                || (
                    $totalDistance === $bestTotalDistance
                    && $outDistance === $bestOutDistance
                    && ($bestInDistance === null || $inDistance < $bestInDistance)
                )
            ) {
                $bestMatch = [
                    'sequence' => $index + 1,
                    'out' => $expectedOut,
                    'in' => $expectedIn,
                ];
                $bestTotalDistance = $totalDistance;
                $bestOutDistance = $outDistance;
                $bestInDistance = $inDistance;
            }
        }

        return $bestMatch;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function expectedOut(
        AttendanceSchedule $schedule,
        array $rule,
    ): CarbonImmutable {
        $baseDate = $schedule->expectedCheckIn->startOfDay();
        $dayOffset = (int) ($rule['out_day_offset'] ?? 0);
        $expectedOut = $baseDate
            ->addDays($dayOffset)
            ->setTimeFromTimeString((string) $rule['out']);

        return $expectedOut->lessThan($schedule->expectedCheckIn)
            ? $expectedOut->addDay()
            : $expectedOut;
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function expectedIn(
        array $rule,
        CarbonImmutable $expectedOut,
    ): CarbonImmutable {
        $dayOffset = (int) ($rule['in_day_offset'] ?? 0);
        $expectedIn = $expectedOut->startOfDay()
            ->addDays($dayOffset)
            ->setTimeFromTimeString((string) $rule['in']);

        return $expectedIn->lessThanOrEqualTo($expectedOut)
            ? $expectedIn->addDay()
            : $expectedIn;
    }
}
