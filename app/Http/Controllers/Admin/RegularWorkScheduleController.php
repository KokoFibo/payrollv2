<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\RegularWorkSchedule;
use App\Support\Attendance\AttendanceCalendarRecalculator;
use App\Support\Attendance\WorkScheduleBreakSynchronizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RegularWorkScheduleController extends Controller
{
    public function __construct(
        private AttendanceCalendarRecalculator $calendarRecalculator,
        private WorkScheduleBreakSynchronizer $breakSynchronizer,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('access-developer-settings');

        [$data, $breaks] = $this->validatedPayload($request);
        $schedule = DB::transaction(function () use ($data, $breaks): RegularWorkSchedule {
            $schedule = RegularWorkSchedule::query()->create($data);
            $this->breakSynchronizer->sync($schedule, $breaks);

            return $schedule;
        });
        $recalculatedCount = $this->recalculateSchedule($schedule, $request->user()->id);

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Jadwal reguler ditambahkan',
            'message' => 'Jadwal reguler berhasil dibuat. '.$recalculatedCount.' attendance dihitung ulang.',
        ]);
    }

    public function update(
        Request $request,
        RegularWorkSchedule $regularWorkSchedule,
    ): RedirectResponse {
        Gate::authorize('access-developer-settings');

        $oldStartsOn = $regularWorkSchedule->starts_on->toImmutable();
        $oldEndsOn = $regularWorkSchedule->ends_on?->toImmutable();
        $oldCompanyId = $regularWorkSchedule->company_id;
        [$data, $breaks] = $this->validatedPayload($request);

        DB::transaction(function () use ($regularWorkSchedule, $data, $breaks): void {
            $regularWorkSchedule->update($data);
            $this->breakSynchronizer->sync($regularWorkSchedule, $breaks);
        });

        $recalculatedCount = $this->calendarRecalculator->recalculateDateRange(
            $oldStartsOn->lessThan($regularWorkSchedule->starts_on)
                ? $oldStartsOn
                : $regularWorkSchedule->starts_on->toImmutable(),
            $this->latestDate($oldEndsOn, $regularWorkSchedule->ends_on?->toImmutable()),
            $this->mergedCompanyIds($oldCompanyId, $regularWorkSchedule->company_id),
            $request->user()->id,
        );

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Jadwal reguler diperbarui',
            'message' => 'Perubahan jadwal reguler berhasil disimpan. '
                .$recalculatedCount.' attendance dihitung ulang.',
        ]);
    }

    public function destroy(
        Request $request,
        RegularWorkSchedule $regularWorkSchedule,
    ): RedirectResponse {
        Gate::authorize('access-developer-settings');

        $startsOn = $regularWorkSchedule->starts_on->toImmutable();
        $endsOn = $this->latestDate($regularWorkSchedule->ends_on?->toImmutable());
        $companyIds = $this->companyIds($regularWorkSchedule->company_id);
        $regularWorkSchedule->delete();
        $recalculatedCount = $this->calendarRecalculator->recalculateDateRange(
            $startsOn,
            $endsOn,
            $companyIds,
            $request->user()->id,
        );

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Jadwal reguler dihapus',
            'message' => 'Jadwal reguler berhasil dihapus. '
                .$recalculatedCount.' attendance dihitung ulang.',
        ]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function validatedPayload(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'directorate_id' => ['nullable', 'integer', 'exists:directorates,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'schedule_profile' => [
                'nullable',
                Rule::in(array_keys(RegularWorkSchedule::PROFILES)),
            ],
            'day_type' => [
                'required',
                Rule::in(array_keys(RegularWorkSchedule::DAY_TYPES)),
            ],
            'shift' => [
                'required',
                Rule::in(array_keys(RegularWorkSchedule::SHIFTS)),
            ],
            'check_in' => ['required', 'date_format:H:i'],
            'check_out' => ['required', 'date_format:H:i'],
            'check_out_day_offset' => ['required', 'integer', 'between:0,2'],
            'standard_work_hours' => ['required', 'numeric', 'min:0.5', 'max:24'],
            'expected_punch_count' => ['required', 'integer', 'between:0,6'],
            'overtime_starts_at' => ['nullable', 'date_format:H:i'],
            'overtime_ends_at' => ['nullable', 'date_format:H:i'],
            'breaks' => ['nullable', 'array', 'max:12'],
            'breaks.*.break_out' => ['required', 'date_format:H:i'],
            'breaks.*.break_in' => ['required', 'date_format:H:i'],
            'breaks.*.break_out_day_offset' => ['nullable', 'integer', 'between:0,2'],
            'breaks.*.break_in_day_offset' => ['nullable', 'integer', 'between:0,2'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $breaks = $validated['breaks'] ?? [];
        unset($validated['breaks']);

        return [$validated, $breaks];
    }

    private function recalculateSchedule(
        RegularWorkSchedule $schedule,
        int $recordedBy,
    ): int {
        return $this->calendarRecalculator->recalculateDateRange(
            $schedule->starts_on->toImmutable(),
            $this->latestDate($schedule->ends_on?->toImmutable()),
            $this->companyIds($schedule->company_id),
            $recordedBy,
        );
    }

    private function latestDate(
        ?CarbonImmutable ...$dates,
    ): CarbonImmutable {
        $latestAttendanceDate = AttendanceRecord::query()->max('attendance_date');
        $latest = collect($dates)
            ->filter()
            ->push(
                $latestAttendanceDate !== null
                    ? CarbonImmutable::parse($latestAttendanceDate)
                    : now()->toImmutable(),
            )
            ->sortDesc()
            ->first();

        return $latest;
    }

    /**
     * @return list<int>|null
     */
    private function companyIds(?int $companyId): ?array
    {
        return $companyId === null ? null : [$companyId];
    }

    /**
     * @return list<int>|null
     */
    private function mergedCompanyIds(?int $oldCompanyId, ?int $newCompanyId): ?array
    {
        if ($oldCompanyId === null || $newCompanyId === null) {
            return null;
        }

        return array_values(array_unique([$oldCompanyId, $newCompanyId]));
    }
}
