<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ImportSalaryAdjustmentRequest;
use App\Models\SalaryAdjustmentBatch;
use App\Models\SalaryAdjustmentHistory;
use App\Support\Payroll\PayrollService;
use App\Support\Payroll\PeriodicSalaryAdjustmentService;
use App\Support\Payroll\SalaryAdjustmentImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SalaryAdjustmentController extends Controller
{
    public function index(
        Request $request,
        PeriodicSalaryAdjustmentService $periodicService,
    ): Response
    {
        Gate::authorize('manage-salary-adjustments');

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'source' => trim((string) $request->query('source', '')),
            'period' => trim((string) $request->query('period', '')),
        ];
        $histories = SalaryAdjustmentHistory::query()
            ->with([
                'karyawan:id,nip,nama',
                'batch:id,original_filename,period_month,created_at',
                'creator:id,name',
            ])
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $query->whereHas('karyawan', function ($query) use ($filters): void {
                    $query->where('nama', 'like', "%{$filters['search']}%")
                        ->orWhere('nip', 'like', "%{$filters['search']}%");
                });
            })
            ->when($filters['source'] !== '', fn ($query) => $query->where('source', $filters['source']))
            ->when($filters['period'] !== '', fn ($query) => $query->where('period_month', $filters['period']))
            ->latest('created_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SalaryAdjustmentHistory $history): array => [
                'id' => $history->id,
                'employee' => [
                    'nip' => $history->karyawan?->nip,
                    'name' => $history->karyawan?->nama,
                ],
                'source' => $history->source,
                'source_label' => SalaryAdjustmentHistory::SOURCES[$history->source] ?? $history->source,
                'period_month' => $history->period_month,
                'old_base_salary' => $history->old_base_salary,
                'new_base_salary' => $history->new_base_salary,
                'base_salary_delta' => $history->base_salary_delta,
                'old_overtime_salary' => $history->old_overtime_salary,
                'new_overtime_salary' => $history->new_overtime_salary,
                'overtime_salary_delta' => $history->overtime_salary_delta,
                'old_thr_amount' => $history->old_thr_amount,
                'new_thr_amount' => $history->new_thr_amount,
                'old_thr_period' => $history->old_thr_period,
                'new_thr_period' => $history->new_thr_period,
                'bonus_amount' => $history->bonus_amount,
                'reason' => $history->reason,
                'notes' => $history->notes,
                'batch' => $history->batch ? [
                    'filename' => $history->batch->original_filename,
                    'period_month' => $history->batch->period_month,
                ] : null,
                'created_by' => $history->creator?->name,
                'created_at' => $history->created_at?->toIso8601String(),
            ]);
        $batches = SalaryAdjustmentBatch::query()
            ->with('creator:id,name')
            ->latest('created_at')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(fn (SalaryAdjustmentBatch $batch): array => [
                'id' => $batch->id,
                'filename' => $batch->original_filename,
                'period_month' => $batch->period_month,
                'total_rows' => $batch->total_rows,
                'changed_rows' => $batch->changed_rows,
                'bonus_adjustments' => $batch->bonus_adjustments,
                'created_by' => $batch->creator?->name,
                'applied_at' => $batch->applied_at?->toIso8601String(),
            ]);
        $periodicFilters = $periodicService->filtersFromRequest($request);

        return Inertia::render('EmployeeSalaryAdjustmentIndex', [
            'histories' => $histories,
            'batches' => $batches,
            'filters' => $filters,
            'initialTab' => $request->query('tab') === 'periodic' ? 'periodic' : 'history',
            'periodicAdjustments' => $periodicService->paginate($periodicFilters),
            'periodicFilters' => $periodicFilters,
            'periodicOptions' => $periodicService->options(),
            'periodicMeta' => $periodicService->meta($periodicFilters),
            'canAdjustMinimumSalary' => $request->user()->can('manage-periodic-minimum-salary'),
            'sources' => collect(SalaryAdjustmentHistory::SOURCES)
                ->map(fn (string $label, string $value): array => compact('value', 'label'))
                ->values()
                ->all(),
        ]);
    }

    public function store(
        ImportSalaryAdjustmentRequest $request,
        SalaryAdjustmentImportService $importService,
        PayrollService $payrollService,
    ): RedirectResponse {
        $result = $importService->import(
            $request->file('file'),
            $request->string('period_month')->toString(),
            $request->user(),
        );
        $payrollService->refreshDraftPeriods();

        return redirect()
            ->route('admin.employees.salary-adjustments.index')
            ->with('toast', [
                'type' => 'success',
                'title' => 'Penyesuaian diterapkan',
                'message' => "{$result['changed_rows']} karyawan diperbarui dan {$result['bonus_adjustments']} bonus sekali bayar dibuat.",
            ]);
    }
}
