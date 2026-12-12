<?php

namespace App\Support\Attendance;

use App\Enums\KaryawanStatus;
use App\Enums\PayrollMethod;
use App\Models\AttendanceRecord;
use App\Models\Karyawan;
use App\Models\LeaveRequest;
use App\Models\PayrollItem;
use App\Models\User;
use App\Support\Payroll\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class LeaveRequestService
{
    public function __construct(
        private readonly NationalHolidayResolver $holidayResolver,
        private readonly LeaveAttachmentStorage $attachments,
        private readonly AnnualLeaveService $annualLeave,
        private readonly LeaveEligibilityService $leaveEligibility,
        private readonly PayrollService $payrollService,
    ) {}

    /**
     * @param  array{karyawan_id: int, type: string, starts_on: string, ends_on: string, reason: string, notes?: string|null}  $data
     */
    public function create(array $data, ?UploadedFile $attachment, User $actor): LeaveRequest
    {
        $startsOn = CarbonImmutable::parse($data['starts_on'])->startOfDay();
        $endsOn = CarbonImmutable::parse($data['ends_on'])->startOfDay();
        $employee = $this->eligibleEmployee((int) $data['karyawan_id'], $startsOn);
        $workingDates = $this->workingDates($startsOn, $endsOn);

        $this->assertNoOverlappingRequest($employee, $startsOn, $endsOn);
        $this->assertNoAttendanceConflicts($employee, $workingDates);
        $this->assertPayrollPeriodIsOpen($employee, $startsOn, $endsOn);

        $storedPath = null;

        try {
            $leaveRequest = DB::transaction(function () use (
                $data,
                $attachment,
                $actor,
                $employee,
                $startsOn,
                $endsOn,
                $workingDates,
                &$storedPath,
            ): LeaveRequest {
                $leaveRequest = LeaveRequest::query()->create([
                    'karyawan_id' => $employee->id,
                    'type' => $data['type'],
                    'starts_on' => $startsOn->toDateString(),
                    'ends_on' => $endsOn->toDateString(),
                    'total_days' => $workingDates->count(),
                    'reason' => $data['reason'],
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
                $plan = $this->annualLeave->prepareUsage(
                    $employee,
                    (bool) ($data['use_annual_leave'] ?? false),
                    $workingDates,
                    $actor,
                );
                $this->annualLeave->applyUsage($leaveRequest, $plan);

                if ($attachment !== null) {
                    $stored = $this->attachments->store($attachment, $leaveRequest);
                    $storedPath = $stored['path'];
                    $leaveRequest->update([
                        'attachment_path' => $stored['path'],
                        'attachment_name' => $stored['name'],
                    ]);
                }

                $this->syncAttendance($leaveRequest, $workingDates, $actor->id, $plan);

                return $leaveRequest->refresh();
            });
        } catch (Throwable $exception) {
            $this->attachments->delete($storedPath);

            throw $exception;
        }

        $this->payrollService->refreshDraftPeriods();

        return $leaveRequest;
    }

    /**
     * @param  array{karyawan_id: int, type: string, starts_on: string, ends_on: string, reason: string, notes?: string|null}  $data
     */
    public function update(
        LeaveRequest $leaveRequest,
        array $data,
        ?UploadedFile $attachment,
        User $actor,
    ): LeaveRequest {
        $startsOn = CarbonImmutable::parse($data['starts_on'])->startOfDay();
        $endsOn = CarbonImmutable::parse($data['ends_on'])->startOfDay();
        $employee = $this->eligibleEmployee((int) $data['karyawan_id'], $startsOn);
        $workingDates = $this->workingDates($startsOn, $endsOn);

        $this->assertEditable($leaveRequest);
        $this->assertNoOverlappingRequest($employee, $startsOn, $endsOn, $leaveRequest->id);
        $this->assertNoAttendanceConflicts($employee, $workingDates, $leaveRequest->id);
        $this->assertPayrollPeriodIsOpen($employee, $startsOn, $endsOn);

        $oldAttachment = $leaveRequest->attachment_path;
        $storedPath = null;

        try {
            DB::transaction(function () use (
                $leaveRequest,
                $data,
                $attachment,
                $actor,
                $employee,
                $startsOn,
                $endsOn,
                $workingDates,
                &$storedPath,
            ): void {
                $attributes = [
                    'karyawan_id' => $employee->id,
                    'type' => $data['type'],
                    'starts_on' => $startsOn->toDateString(),
                    'ends_on' => $endsOn->toDateString(),
                    'total_days' => $workingDates->count(),
                    'reason' => $data['reason'],
                    'notes' => $data['notes'] ?? null,
                    'updated_by' => $actor->id,
                ];

                if ($attachment !== null) {
                    $stored = $this->attachments->store($attachment, $leaveRequest);
                    $storedPath = $stored['path'];
                    $attributes['attachment_path'] = $stored['path'];
                    $attributes['attachment_name'] = $stored['name'];
                }

                $leaveRequest->update($attributes);
                $this->annualLeave->releaseUsage($leaveRequest);
                $plan = $this->annualLeave->prepareUsage(
                    $employee,
                    (bool) ($data['use_annual_leave'] ?? false),
                    $workingDates,
                    $actor,
                );
                $this->annualLeave->applyUsage($leaveRequest, $plan);
                AttendanceRecord::query()
                    ->where('leave_request_id', $leaveRequest->id)
                    ->delete();
                $this->syncAttendance($leaveRequest->refresh(), $workingDates, $actor->id, $plan);
            });
        } catch (Throwable $exception) {
            $this->attachments->delete($storedPath);

            throw $exception;
        }

        if ($attachment !== null) {
            $this->attachments->delete($oldAttachment);
        }

        $this->payrollService->refreshDraftPeriods();

        return $leaveRequest->refresh();
    }

    public function delete(LeaveRequest $leaveRequest): void
    {
        $this->assertEditable($leaveRequest);
        $path = $leaveRequest->attachment_path;

        DB::transaction(function () use ($leaveRequest): void {
            $this->annualLeave->releaseUsage($leaveRequest);
            AttendanceRecord::query()
                ->where('leave_request_id', $leaveRequest->id)
                ->delete();
            $leaveRequest->delete();
        });

        $this->attachments->delete($path);
        $this->payrollService->refreshDraftPeriods();
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(array $data, User $actor): array
    {
        $startsOn = CarbonImmutable::parse($data['starts_on'])->startOfDay();
        $employee = $this->eligibleEmployee((int) $data['karyawan_id'], $startsOn);
        $workingDates = $this->workingDates(
            $startsOn,
            CarbonImmutable::parse($data['ends_on'])->startOfDay(),
        );
        $plan = $this->annualLeave->prepareUsage(
            $employee,
            (bool) ($data['use_annual_leave'] ?? false),
            $workingDates,
            $actor,
        );

        return [
            'working_days' => (float) $workingDates->count(),
            'paid_days' => $plan['annual_leave_days'],
            'unpaid_days' => $plan['unpaid_absence_days'],
            'payroll_status' => $plan['payroll_status'],
            'use_annual_leave' => $plan['use_annual_leave'],
            'balances' => collect($plan['usages'])
                ->map(fn (array $usage): array => [
                    'year' => $usage['balance']->year,
                    'available_days' => $usage['balance']->availableDays(),
                    'used_for_request' => $usage['days'],
                ])
                ->values()
                ->all(),
        ];
    }

    private function eligibleEmployee(int $employeeId, CarbonImmutable $startsOn): Karyawan
    {
        $employee = Karyawan::query()->find($employeeId);

        if (
            $employee === null
            || ! in_array($employee->status_karyawan?->value, KaryawanStatus::valuesForFilter('active'), true)
            || $employee->metode_penggajian !== PayrollMethod::Monthly
        ) {
            throw ValidationException::withMessages([
                'karyawan_id' => 'Form hanya berlaku untuk karyawan aktif dengan penggajian bulanan.',
            ]);
        }

        $this->leaveEligibility->assertRequestEligible($employee, $startsOn);

        return $employee;
    }

    /**
     * @return Collection<int, CarbonImmutable>
     */
    private function workingDates(CarbonImmutable $startsOn, CarbonImmutable $endsOn)
    {
        $dates = collect();

        for ($date = $startsOn; $date->lessThanOrEqualTo($endsOn); $date = $date->addDay()) {
            if ($date->isSunday() || $this->holidayResolver->findFor($date) !== null) {
                continue;
            }

            $dates->push($date);
        }

        if ($dates->isEmpty()) {
            throw ValidationException::withMessages([
                'starts_on' => 'Rentang tanggal tidak memiliki hari kerja.',
            ]);
        }

        return $dates;
    }

    private function assertNoOverlappingRequest(
        Karyawan $employee,
        CarbonImmutable $startsOn,
        CarbonImmutable $endsOn,
        ?int $ignoreId = null,
    ): void {
        $exists = LeaveRequest::query()
            ->where('karyawan_id', $employee->id)
            ->whereDate('starts_on', '<=', $endsOn->toDateString())
            ->whereDate('ends_on', '>=', $startsOn->toDateString())
            ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'starts_on' => 'Terdapat pengajuan lain pada rentang tanggal tersebut.',
            ]);
        }
    }

    private function assertNoAttendanceConflicts(
        Karyawan $employee,
        $workingDates,
        ?int $ignoreLeaveRequestId = null,
    ): void {
        $conflictExists = AttendanceRecord::query()
            ->where('karyawan_id', $employee->id)
            ->whereIn('attendance_date', $workingDates->map->toDateString()->all())
            ->when(
                $ignoreLeaveRequestId !== null,
                fn ($query) => $query->where(function ($query) use ($ignoreLeaveRequestId): void {
                    $query->whereNull('leave_request_id')
                        ->orWhere('leave_request_id', '!=', $ignoreLeaveRequestId);
                }),
            )
            ->exists();

        if ($conflictExists) {
            throw ValidationException::withMessages([
                'starts_on' => 'Terdapat attendance pada tanggal yang dipilih. Selesaikan konflik terlebih dahulu.',
            ]);
        }
    }

    private function assertPayrollPeriodIsOpen(
        Karyawan $employee,
        CarbonImmutable $startsOn,
        CarbonImmutable $endsOn,
    ): void {
        $isLocked = PayrollItem::query()
            ->where('karyawan_id', $employee->id)
            ->whereHas('period', function ($query) use ($startsOn, $endsOn): void {
                $query->whereIn('status', ['processed', 'paid'])
                    ->whereDate('start_date', '<=', $endsOn->toDateString())
                    ->whereDate('end_date', '>=', $startsOn->toDateString());
            })
            ->exists();

        if ($isLocked) {
            throw ValidationException::withMessages([
                'starts_on' => 'Periode payroll terkait sudah diproses atau dibayar.',
            ]);
        }
    }

    private function assertEditable(LeaveRequest $leaveRequest): void
    {
        $this->assertPayrollPeriodIsOpen(
            $leaveRequest->karyawan,
            $leaveRequest->starts_on->toImmutable(),
            $leaveRequest->ends_on->toImmutable(),
        );
    }

    private function syncAttendance(
        LeaveRequest $leaveRequest,
        $workingDates,
        int $recordedBy,
        ?array $annualLeavePlan = null,
    ): void {
        $now = now();
        $rows = $workingDates->map(fn (CarbonImmutable $date): array => [
            'karyawan_id' => $leaveRequest->karyawan_id,
            'attendance_date' => $date->toDateString(),
            'status' => $leaveRequest->type,
            'leave_request_id' => $leaveRequest->id,
            'is_paid_absence' => in_array(
                $date->toDateString(),
                $annualLeavePlan['paid_dates'] ?? [],
                true,
            ),
            'worked_hours' => 0,
            'worked_days' => 0,
            'overtime_hours' => 0,
            'holiday_worked_hours' => 0,
            'holiday_overtime_hours' => 0,
            'night_shift_allowance' => 0,
            'raw_punch_count' => 0,
            'effective_punch_count' => 0,
            'duplicate_punch_count' => 0,
            'ignored_punch_count' => 0,
            'late_minutes' => 0,
            'late_penalty_hours' => null,
            'early_leave_minutes' => 0,
            'has_missing_punch' => false,
            'has_duplicate_punch' => false,
            'requires_review' => false,
            'notes' => LeaveRequest::TYPES[$leaveRequest->type].': '.$leaveRequest->reason,
            'recorded_by' => $recordedBy,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        AttendanceRecord::query()->insert($rows);
    }
}
