<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavePayrollAttendanceExemptionRequest;
use App\Models\PayrollAttendanceExemption;
use App\Support\Payroll\PayrollService;
use App\Support\PayrollAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PayrollAttendanceExemptionController extends Controller
{
    public function store(
        SavePayrollAttendanceExemptionRequest $request,
        PayrollService $payrollService,
        PayrollAuditService $audit,
    ): RedirectResponse {
        Gate::authorize('access-developer-settings');
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request, $payrollService, $audit): void {
            $exemption = PayrollAttendanceExemption::query()->create([
                ...$validated,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $payrollService->refreshDraftPeriods();
            $audit->record(
                eventType: 'payroll_attendance_exemption_created',
                subjectType: 'payroll_attendance_exemption',
                subjectId: $exemption->id,
                subjectLabel: 'Exemption presensi '.$exemption->karyawan->nama,
                metadata: $validated,
                employee: $exemption->karyawan,
                actor: $request->user(),
            );
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Karyawan tanpa presensi ditambahkan',
            'message' => 'Payroll draft dan tampilan presensi akan mengikuti periode exemption.',
        ]);
    }

    public function update(
        SavePayrollAttendanceExemptionRequest $request,
        PayrollAttendanceExemption $payrollAttendanceExemption,
        PayrollService $payrollService,
        PayrollAuditService $audit,
    ): RedirectResponse {
        Gate::authorize('access-developer-settings');
        $validated = $request->validated();

        DB::transaction(function () use (
            $validated,
            $request,
            $payrollAttendanceExemption,
            $payrollService,
            $audit,
        ): void {
            $payrollAttendanceExemption->update([
                ...$validated,
                'updated_by' => $request->user()->id,
            ]);
            $payrollService->refreshDraftPeriods();
            $audit->record(
                eventType: 'payroll_attendance_exemption_updated',
                subjectType: 'payroll_attendance_exemption',
                subjectId: $payrollAttendanceExemption->id,
                subjectLabel: 'Exemption presensi '.$payrollAttendanceExemption->karyawan->nama,
                changes: $audit->changesFor(
                    $payrollAttendanceExemption,
                    PayrollAuditService::PAYROLL_ATTENDANCE_EXEMPTION_FIELDS,
                    'updated',
                ),
                employee: $payrollAttendanceExemption->karyawan,
                actor: $request->user(),
            );
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Exemption diperbarui',
            'message' => 'Perubahan diterapkan ke payroll draft dan attendance.',
        ]);
    }

    public function destroy(
        PayrollAttendanceExemption $payrollAttendanceExemption,
        PayrollService $payrollService,
        PayrollAuditService $audit,
    ): RedirectResponse {
        Gate::authorize('access-developer-settings');
        $employee = $payrollAttendanceExemption->karyawan;

        DB::transaction(function () use (
            $payrollAttendanceExemption,
            $payrollService,
            $audit,
            $employee,
        ): void {
            $exemptionId = $payrollAttendanceExemption->id;
            $payrollAttendanceExemption->delete();
            $payrollService->refreshDraftPeriods();
            $audit->record(
                eventType: 'payroll_attendance_exemption_deleted',
                subjectType: 'payroll_attendance_exemption',
                subjectId: $exemptionId,
                subjectLabel: 'Exemption presensi '.$employee->nama,
                employee: $employee,
            );
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Exemption dihapus',
            'message' => 'Karyawan kembali mengikuti attendance normal pada periode tersebut.',
        ]);
    }
}
