<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NationalHoliday;
use App\Support\Attendance\AttendanceCalendarRecalculator;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NationalHolidayController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('manage-payroll');

        return Inertia::render('HolidayIndex', [
            'holidays' => NationalHoliday::query()
                ->where('country_code', 'ID')
                ->orderByDesc('starts_on')
                ->orderBy('name')
                ->get()
                ->map(fn (NationalHoliday $holiday): array => [
                    'id' => $holiday->id,
                    'name' => $holiday->name,
                    'starts_on' => $holiday->starts_on?->toDateString(),
                    'ends_on' => ($holiday->ends_on ?? $holiday->starts_on)?->toDateString(),
                    'year' => $holiday->year,
                    'total_days' => $holiday->total_days,
                    'is_active' => $holiday->is_active,
                    'source' => $holiday->source,
                    'source_url' => $holiday->source_url,
                ])
                ->all(),
            'canManage' => $request->user()->can('manage-national-holidays'),
        ]);
    }

    public function store(
        Request $request,
        AttendanceCalendarRecalculator $calendarRecalculator,
    ): RedirectResponse {
        Gate::authorize('manage-national-holidays');

        $validated = $this->validatedData($request);
        $recalculatedCount = 0;

        DB::transaction(function () use (
            $validated,
            $request,
            $calendarRecalculator,
            &$recalculatedCount,
        ): void {
            $holiday = NationalHoliday::query()->create([
                ...$validated,
                'country_code' => 'ID',
                'source' => 'Input manual',
                'source_url' => null,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $recalculatedCount = $this->recalculateHoliday(
                $holiday,
                $request->user()->id,
                $calendarRecalculator,
            );
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Hari libur ditambahkan',
            'message' => 'Kalender hari libur nasional berhasil diperbarui. '
                .$recalculatedCount.' attendance dihitung ulang.',
        ]);
    }

    public function update(
        Request $request,
        NationalHoliday $nationalHoliday,
        AttendanceCalendarRecalculator $calendarRecalculator,
    ): RedirectResponse {
        Gate::authorize('manage-national-holidays');

        $validated = $this->validatedData($request);
        $oldStartsOn = $nationalHoliday->starts_on?->toImmutable();
        $oldEndsOn = $nationalHoliday->ends_on?->toImmutable();
        $recalculatedCount = 0;

        DB::transaction(function () use (
            $nationalHoliday,
            $validated,
            $oldStartsOn,
            $oldEndsOn,
            $request,
            $calendarRecalculator,
            &$recalculatedCount,
        ): void {
            $nationalHoliday->update([
                ...$validated,
                'updated_by' => $request->user()->id,
            ]);
            $recalculatedCount += $this->recalculateRange(
                $oldStartsOn,
                $oldEndsOn,
                $request->user()->id,
                $calendarRecalculator,
            );
            $recalculatedCount += $this->recalculateHoliday(
                $nationalHoliday->refresh(),
                $request->user()->id,
                $calendarRecalculator,
            );
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Hari libur diperbarui',
            'message' => 'Perubahan kalender hari libur berhasil disimpan. '
                .$recalculatedCount.' attendance dihitung ulang.',
        ]);
    }

    public function destroy(
        Request $request,
        NationalHoliday $nationalHoliday,
        AttendanceCalendarRecalculator $calendarRecalculator,
    ): RedirectResponse {
        Gate::authorize('manage-national-holidays');

        $oldStartsOn = $nationalHoliday->starts_on?->toImmutable();
        $oldEndsOn = $nationalHoliday->ends_on?->toImmutable();
        $recalculatedCount = 0;

        DB::transaction(function () use (
            $nationalHoliday,
            $oldStartsOn,
            $oldEndsOn,
            $request,
            $calendarRecalculator,
            &$recalculatedCount,
        ): void {
            $nationalHoliday->delete();
            $recalculatedCount = $this->recalculateRange(
                $oldStartsOn,
                $oldEndsOn,
                $request->user()->id,
                $calendarRecalculator,
            );
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Hari libur dihapus',
            'message' => 'Data hari libur berhasil dihapus. '
                .$recalculatedCount.' attendance dihitung ulang.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'is_active' => ['required', 'boolean'],
        ]);

        $validated['ends_on'] = $validated['ends_on'] ?? $validated['starts_on'];
        $validated['total_days'] = CarbonImmutable::parse($validated['starts_on'])
            ->diffInDays(CarbonImmutable::parse($validated['ends_on'])) + 1;
        $validated['year'] = CarbonImmutable::parse($validated['starts_on'])->year;

        return $validated;
    }

    private function recalculateHoliday(
        NationalHoliday $holiday,
        int $recordedBy,
        AttendanceCalendarRecalculator $calendarRecalculator,
    ): int {
        return $this->recalculateRange(
            $holiday->starts_on?->toImmutable(),
            $holiday->ends_on?->toImmutable(),
            $recordedBy,
            $calendarRecalculator,
        );
    }

    private function recalculateRange(
        ?CarbonImmutable $startsOn,
        ?CarbonImmutable $endsOn,
        int $recordedBy,
        AttendanceCalendarRecalculator $calendarRecalculator,
    ): int {
        if ($startsOn === null) {
            return 0;
        }

        return $calendarRecalculator->recalculateDateRange(
            $startsOn,
            $endsOn ?? $startsOn,
            null,
            $recordedBy,
        );
    }
}
