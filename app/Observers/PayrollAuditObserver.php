<?php

namespace App\Observers;

use App\Models\AdminVisibilitySetting;
use App\Models\AttendanceRecord;
use App\Models\Karyawan;
use App\Models\PayrollAdjustment;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Models\PayrollVariable;
use App\Models\Setting;
use App\Support\PayrollAuditService;
use Illuminate\Database\Eloquent\Model;

class PayrollAuditObserver
{
    private const PRESENT_ATTENDANCE_STATUSES = ['present', 'late', 'remote'];

    private const NON_PRESENT_ATTENDANCE_STATUSES = ['absent', 'leave', 'sick', 'permission'];

    private const ATTENDANCE_WORK_FIELDS = [
        'first_in',
        'first_out',
        'second_in',
        'second_out',
        'overtime_in',
        'overtime_out',
        'first_out_day_offset',
        'second_in_day_offset',
        'second_out_day_offset',
        'overtime_in_day_offset',
        'overtime_out_day_offset',
        'worked_hours',
        'overtime_hours',
        'holiday_worked_hours',
        'holiday_overtime_hours',
        'night_shift_allowance',
        'late_minutes',
        'late_penalty_hours',
        'early_leave_minutes',
    ];

    public function __construct(
        private PayrollAuditService $auditService,
    ) {}

    public function created(Model $model): void
    {
        $this->record($model, 'created');
    }

    public function updated(Model $model): void
    {
        $this->record($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        $this->record($model, 'deleted');
    }

    private function record(Model $model, string $mode): void
    {
        if ($model instanceof Karyawan) {
            $changes = $this->auditService->changesFor(
                $model,
                PayrollAuditService::EMPLOYEE_FIELDS,
                $mode,
            );

            if ($changes === []) {
                return;
            }

            $this->auditService->record(
                eventType: 'employee_'.$mode,
                subjectType: 'karyawan',
                subjectId: $model->id,
                subjectLabel: "{$model->nip} - {$model->nama}",
                changes: $changes,
                employee: $model,
            );

            return;
        }

        if ($model instanceof AttendanceRecord) {
            $employee = $model->relationLoaded('karyawan')
                ? $model->karyawan
                : Karyawan::query()->find($model->karyawan_id);
            $changes = $this->auditService->changesFor(
                $model,
                PayrollAuditService::ATTENDANCE_FIELDS,
                $mode,
            );
            $changes = $this->attendanceChanges($model, $changes, $mode);

            if ($changes === []) {
                return;
            }

            $this->auditService->record(
                eventType: 'attendance_'.$mode,
                subjectType: 'attendance_record',
                subjectId: $model->id,
                subjectLabel: "Attendance #{$model->id} · "
                    .$model->attendance_date->toDateString(),
                changes: $changes,
                metadata: ['attendance_date' => $model->attendance_date->toDateString()],
                employee: $employee instanceof Karyawan ? $employee : null,
            );

            return;
        }

        if ($model instanceof PayrollPeriod) {
            $changes = $this->auditService->changesFor(
                $model,
                PayrollAuditService::PAYROLL_PERIOD_FIELDS,
                $mode,
            );

            if ($changes === []) {
                return;
            }

            $this->auditService->record(
                eventType: 'payroll_period_'.$mode,
                subjectType: 'payroll_period',
                subjectId: $model->id,
                subjectLabel: $model->name,
                changes: $changes,
                metadata: ['pay_date' => $model->pay_date?->toDateString()],
            );

            return;
        }

        if ($model instanceof PayrollItem) {
            $employee = $model->relationLoaded('karyawan')
                ? $model->karyawan
                : Karyawan::query()->find($model->karyawan_id);
            $changes = $this->auditService->changesFor(
                $model,
                PayrollAuditService::PAYROLL_ITEM_FIELDS,
                $mode,
            );

            if ($changes === []) {
                return;
            }

            $this->auditService->record(
                eventType: 'payroll_item_'.$mode,
                subjectType: 'payroll_item',
                subjectId: $model->id,
                subjectLabel: "Payroll item #{$model->id}",
                changes: $changes,
                metadata: ['payroll_period_id' => $model->payroll_period_id],
                employee: $employee instanceof Karyawan ? $employee : null,
            );

            return;
        }

        if ($model instanceof PayrollAdjustment) {
            $employee = $model->relationLoaded('karyawan')
                ? $model->karyawan
                : Karyawan::query()->find($model->karyawan_id);
            $changes = $this->auditService->changesFor(
                $model,
                PayrollAuditService::PAYROLL_ADJUSTMENT_FIELDS,
                $mode,
            );

            if ($changes === []) {
                return;
            }

            $this->auditService->record(
                eventType: 'payroll_adjustment_'.$mode,
                subjectType: 'payroll_adjustment',
                subjectId: $model->id,
                subjectLabel: "{$model->name} · {$model->type}",
                changes: $changes,
                employee: $employee instanceof Karyawan ? $employee : null,
            );

            return;
        }

        if ($model instanceof PayrollVariable) {
            $changes = $this->auditService->changesFor(
                $model,
                PayrollAuditService::PAYROLL_VARIABLE_FIELDS,
                $mode,
            );

            if ($changes === []) {
                return;
            }

            $this->auditService->record(
                eventType: 'payroll_variable_'.$mode,
                subjectType: 'payroll_variable',
                subjectId: $model->id,
                subjectLabel: $model->name,
                changes: $changes,
            );

            return;
        }

        if ($model instanceof Setting) {
            if (! in_array($model->group, ['payroll', 'attendance'], true)) {
                return;
            }

            $label = $model->label ?: $model->key;
            $changes = $this->auditService->changesFor(
                $model,
                ['value' => $label],
                $mode,
            );

            if ($changes === []) {
                return;
            }

            $this->auditService->record(
                eventType: 'payroll_setting_'.$mode,
                subjectType: 'setting',
                subjectId: $model->id,
                subjectLabel: $label,
                changes: $changes,
                metadata: ['group' => $model->group, 'key' => $model->key],
            );

            return;
        }

        if ($model instanceof AdminVisibilitySetting) {
            $changes = $this->auditService->changesFor(
                $model,
                PayrollAuditService::VISIBILITY_FIELDS,
                $mode,
            );

            if ($changes === []) {
                return;
            }

            $this->auditService->record(
                eventType: 'payroll_setting_'.$mode,
                subjectType: 'admin_visibility_setting',
                subjectId: $model->id,
                subjectLabel: 'Konfigurasi payroll dan attendance',
                changes: $changes,
            );
        }
    }

    /**
     * @param  list<array{field: string, label: string, old: mixed, new: mixed}>  $changes
     * @return list<array{field: string, label: string, old: mixed, new: mixed}>
     */
    private function attendanceChanges(AttendanceRecord $record, array $changes, string $mode): array
    {
        if ($mode === 'deleted' || $changes === []) {
            return $changes;
        }

        $status = (string) $record->status;
        $originalStatus = (string) $record->getOriginal('status');
        $changedFields = collect($changes)->pluck('field');
        $hasWorkChange = $changedFields->intersect(self::ATTENDANCE_WORK_FIELDS)->isNotEmpty();
        $statusChanged = $changedFields->contains('status');
        $wasPresent = in_array($originalStatus, self::PRESENT_ATTENDANCE_STATUSES, true);
        $isPresent = in_array($status, self::PRESENT_ATTENDANCE_STATUSES, true);
        $isNonPresent = in_array($status, self::NON_PRESENT_ATTENDANCE_STATUSES, true);

        if ($wasPresent && $isPresent) {
            return [];
        }

        if ($mode === 'created' && $isPresent) {
            return [];
        }

        if ($isNonPresent) {
            return $statusChanged || $hasWorkChange ? $changes : [];
        }

        return $changes;
    }
}
