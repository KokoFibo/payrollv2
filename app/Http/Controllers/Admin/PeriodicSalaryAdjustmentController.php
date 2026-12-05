<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\PeriodicSalaryAdjustmentRequest;
use App\Http\Requests\UpdatePeriodicSalaryRequest;
use App\Models\Karyawan;
use App\Support\Payroll\KaryawanExcelExporter;
use App\Support\Payroll\PayrollService;
use App\Support\Payroll\PeriodicSalaryAdjustmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PeriodicSalaryAdjustmentController extends Controller
{
    public function increment(
        PeriodicSalaryAdjustmentRequest $request,
        PeriodicSalaryAdjustmentService $adjustments,
        PayrollService $payroll,
    ): RedirectResponse {
        $filters = $adjustments->filtersFromRequest($request);
        $changed = $adjustments->increment(
            $filters,
            $request->user(),
            (string) Str::uuid(),
        );

        if ($changed > 0) {
            $payroll->refreshDraftPeriods();
        }

        return $this->redirectToPeriodic($filters, [
            'type' => 'success',
            'title' => 'Kenaikan gaji diterapkan',
            'message' => $changed.' karyawan mendapatkan kenaikan Rp100.000.',
        ]);
    }

    public function update(
        UpdatePeriodicSalaryRequest $request,
        Karyawan $karyawan,
        PeriodicSalaryAdjustmentService $adjustments,
        PayrollService $payroll,
    ): RedirectResponse {
        $filters = $adjustments->filtersFromRequest($request);
        $changed = $adjustments->updateSalary(
            $karyawan,
            $filters,
            $request->integer('new_salary'),
            $request->user(),
            (string) Str::uuid(),
        );

        if ($changed) {
            $payroll->refreshDraftPeriods();
        }

        return $this->redirectToPeriodic($filters, [
            'type' => 'success',
            'title' => 'Gaji karyawan diperbarui',
            'message' => $changed
                ? 'Gaji '.$karyawan->nama.' berhasil disesuaikan.'
                : 'Gaji karyawan tidak berubah.',
        ]);
    }

    public function minimum(
        Request $request,
        PeriodicSalaryAdjustmentService $adjustments,
        PayrollService $payroll,
    ): RedirectResponse {
        Gate::authorize('manage-periodic-minimum-salary');
        $changed = $adjustments->adjustMinimum(
            $request->user(),
            (string) Str::uuid(),
        );

        if ($changed > 0) {
            $payroll->refreshDraftPeriods();
        }

        return redirect()
            ->route('admin.employees.salary-adjustments.index', ['tab' => 'periodic'])
            ->with('toast', [
                'type' => 'success',
                'title' => 'Gaji minimum diterapkan',
                'message' => $changed.' karyawan disesuaikan ke Rp2.200.000.',
            ]);
    }

    public function undo(
        Request $request,
        PeriodicSalaryAdjustmentService $adjustments,
        PayrollService $payroll,
    ): RedirectResponse {
        Gate::authorize('manage-salary-adjustments');
        $validated = $request->validate([
            'operation_id' => ['required', 'string', 'max:80'],
        ]);
        $changed = $adjustments->undo(
            $validated['operation_id'],
            $request->user(),
        );

        if ($changed > 0) {
            $payroll->refreshDraftPeriods();
        }

        return redirect()
            ->route('admin.employees.salary-adjustments.index', ['tab' => 'periodic'])
            ->with('toast', [
                'type' => 'success',
                'title' => 'Perubahan gaji dibatalkan',
                'message' => $changed.' penyesuaian gaji berhasil di-undo.',
            ]);
    }

    public function export(
        PeriodicSalaryAdjustmentRequest $request,
        PeriodicSalaryAdjustmentService $adjustments,
        KaryawanExcelExporter $exporter,
    ): BinaryFileResponse {
        $filters = $adjustments->filtersFromRequest($request);
        $meta = $adjustments->meta($filters);
        $title = 'Rekomendasi Gaji '.$filters['tenure'].' Bulan · '
            .number_format($meta['recommendation'], 0, ',', '.').' · '
            .'Tanpa Customs Affairs dan GA';
        $path = $exporter->export(
            $adjustments->exportEmployees($filters),
            'rekomendasi-gaji-'.$filters['tenure'].'-bulan-'.now()->format('Ymd-His').'.xlsx',
            $request->user(),
            $title,
        );

        return response()
            ->download($path, basename($path))
            ->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  array{type: string, title: string, message: string}  $toast
     */
    private function redirectToPeriodic(array $filters, array $toast): RedirectResponse
    {
        return redirect()
            ->route('admin.employees.salary-adjustments.index', [
                'tab' => 'periodic',
                'periodic_tenure' => $filters['tenure'],
                'periodic_search' => $filters['search'],
                'periodic_company' => $filters['company_id'],
                'periodic_directorate' => $filters['directorate_id'],
                'periodic_department' => $filters['department_id'],
                'periodic_jabatan' => $filters['jabatan_id'],
            ])
            ->with('toast', $toast);
    }
}
