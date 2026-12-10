<?php

namespace App\Http\Controllers\Admin;

use App\Enums\KaryawanStatus;
use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Models\PayrollAdjustmentApplication;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use App\Support\FrontendTableColumnSettings;
use App\Support\Payroll\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PayrollController extends Controller
{
    public function __construct(
        private readonly FrontendTableColumnSettings $tableColumns,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('manage-payroll');

        $periods = PayrollPeriod::query()
            ->withCount('items')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString()
            ->through(fn (PayrollPeriod $period): array => [
                'id' => $period->id,
                'name' => $period->name,
                'period_month' => $period->period_month,
                'start_date' => $period->start_date->toDateString(),
                'end_date' => $period->end_date->toDateString(),
                'pay_date' => $period->pay_date->toDateString(),
                'status' => $period->status,
                'status_label' => PayrollPeriod::STATUSES[$period->status] ?? $period->status,
                'total_gross' => $period->total_gross,
                'total_deductions' => $period->total_deductions,
                'total_net' => $period->total_net,
                'items_count' => $period->items_count,
            ]);

        return Inertia::render('Payroll/Index', [
            'periods' => $periods,
            'stats' => [
                'activeEmployees' => Karyawan::query()
                    ->whereIn('status_karyawan', KaryawanStatus::valuesForFilter('active'))
                    ->count(),
                'draftPeriods' => PayrollPeriod::query()->where('status', 'draft')->count(),
                'processedPeriods' => PayrollPeriod::query()->where('status', 'processed')->count(),
                'paidThisYear' => PayrollPeriod::query()
                    ->where('status', 'paid')
                    ->whereYear('pay_date', now()->year)
                    ->sum('total_net'),
            ],
        ]);
    }

    public function store(Request $request, PayrollService $payrollService): RedirectResponse
    {
        Gate::authorize('manage-payroll');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:payroll_periods,name'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'pay_date' => ['required', 'date', 'after_or_equal:end_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $period = $payrollService->createPeriod($validated, $request->user());

        return redirect()
            ->route('admin.payroll.show', $period)
            ->with('toast', [
                'type' => 'success',
                'title' => 'Periode payroll dibuat',
                'message' => "{$period->items()->count()} karyawan aktif masuk ke periode {$period->name}.",
            ]);
    }

    public function show(Request $request, PayrollPeriod $payrollPeriod): Response
    {
        Gate::authorize('manage-payroll');

        $sortMap = collect(config('frontend_tables.pages.payroll.columns', []))
            ->filter(fn (array $column): bool => isset($column['sort']))
            ->mapWithKeys(fn (array $column): array => [$column['sort'] => $column['sort']])
            ->all();
        $sortField = (string) $request->query('sort', '');
        $sortDirection = strtolower((string) $request->query('direction', 'asc')) === 'desc'
            ? 'desc'
            : 'asc';
        $itemsQuery = $payrollPeriod->items()
            ->with([
                'karyawan:id,nip,nama,department_id,jabatan_id',
                'karyawan.department:id,name',
                'karyawan.jabatan:id,name',
            ])
            ->when(
                array_key_exists($sortField, $sortMap),
                fn ($query) => $query->orderBy($sortMap[$sortField], $sortDirection),
            )
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();
        $items = $itemsQuery;

        $applications = PayrollAdjustmentApplication::query()
            ->where('payroll_period_id', $payrollPeriod->id)
            ->whereIn('karyawan_id', $items->getCollection()->pluck('karyawan_id'))
            ->orderBy('type')
            ->orderBy('name')
            ->get()
            ->groupBy('karyawan_id');

        $items = $items
            ->through(function (PayrollItem $item) use ($applications): array {
                $extraRow = [
                    'employment_status' => $item->employment_status,
                    'outsource_type' => $item->outsource_type,
                    'bank_name' => $item->bank_name,
                    'bank_account' => $item->bank_account,
                    'company_name' => $item->company_name,
                    'directorate_name' => $item->directorate_name,
                    'position_name' => $item->position_name,
                    'paid_leave_days' => (float) $item->paid_leave_days,
                    'annual_leave_days' => (float) $item->annual_leave_days,
                    'unpaid_leave_days' => (float) $item->unpaid_leave_days,
                    'night_shift_units' => (float) $item->night_shift_units,
                    'company_jht' => $item->company_jht,
                    'company_jp' => $item->company_jp,
                    'company_jkk' => $item->company_jkk,
                    'company_jkm' => $item->company_jkm,
                    'company_health' => $item->company_health,
                    'taxable_income' => $item->taxable_income,
                    'ter_rate' => (float) $item->ter_rate,
                    'employer_cost_total' => $item->employer_cost_total,
                    'total_company_cost' => $item->total_company_cost,
                ];

                return [
                    'id' => $item->id,
                    'employee' => [
                        'name' => $item->employee_name ?: $item->karyawan->nama,
                        'nip' => $item->employee_nip ?: $item->karyawan->nip,
                        'department' => $item->department_name ?: $item->karyawan->department?->name,
                        'position' => $item->position_name ?: $item->karyawan->jabatan?->name,
                        'status' => $item->employment_status,
                        'outsource' => $item->outsource_type,
                    ],
                    'work_days' => (float) $item->work_days,
                    'paid_leave_days' => (float) $item->paid_leave_days,
                    'unpaid_leave_days' => (float) $item->unpaid_leave_days,
                    'attendance_exempt' => $item->attendance_exempt,
                    'attendance_exempt_reason' => $item->attendance_exempt_reason,
                    'overtime_hours' => (float) $item->overtime_hours,
                    'night_shift_units' => (float) $item->night_shift_units,
                    'base_salary' => $item->base_salary,
                    'regular_work_salary' => $item->regular_work_salary,
                    'overtime_salary' => $item->overtime_salary,
                    'allowances' => $item->allowances,
                    'bonus' => $item->bonus,
                    'thr_salary' => $item->thr_salary,
                    'gross_salary' => $item->gross_salary,
                    'employee_jht' => $item->employee_jht,
                    'employee_jp' => $item->employee_jp,
                    'employee_health' => $item->employee_health,
                    'dependent_health' => $item->dependent_health,
                    'missing_punch_penalty' => $item->missing_punch_penalty,
                    'company_jht' => $item->company_jht,
                    'company_jp' => $item->company_jp,
                    'company_jkk' => $item->company_jkk,
                    'company_jkm' => $item->company_jkm,
                    'company_health' => $item->company_health,
                    'taxable_income' => $item->taxable_income,
                    'ter_category' => $item->ter_category,
                    'ter_rate' => (float) $item->ter_rate,
                    'pph21' => $item->pph21,
                    'tax_status' => $item->tax_status,
                    'bpjs_employee' => $item->bpjs_employee,
                    'other_deduction' => $item->other_deduction,
                    'total_deductions' => $item->total_deductions,
                    'net_salary' => $item->net_salary,
                    'employer_cost_total' => $item->employer_cost_total,
                    'total_company_cost' => $item->total_company_cost,
                    'adjustments' => $applications
                        ->get($item->karyawan_id, collect())
                        ->map(fn (PayrollAdjustmentApplication $application): array => [
                            'name' => $application->name,
                            'type' => $application->type,
                            'amount' => $application->amount,
                        ])
                        ->values(),
                    'extra_values' => $this->tableColumns->extraValues($extraRow, 'payroll'),
                ];
            });

        return Inertia::render('Payroll/Show', [
            'period' => [
                'id' => $payrollPeriod->id,
                'name' => $payrollPeriod->name,
                'start_date' => $payrollPeriod->start_date->toDateString(),
                'end_date' => $payrollPeriod->end_date->toDateString(),
                'pay_date' => $payrollPeriod->pay_date->toDateString(),
                'status' => $payrollPeriod->status,
                'status_label' => PayrollPeriod::STATUSES[$payrollPeriod->status] ?? $payrollPeriod->status,
                'period_month' => $payrollPeriod->period_month,
                'total_gross' => $payrollPeriod->total_gross,
                'total_deductions' => $payrollPeriod->total_deductions,
                'total_net' => $payrollPeriod->total_net,
                'total_employer_cost' => $payrollPeriod->total_employer_cost,
                'total_company_cost' => $payrollPeriod->total_company_cost,
                'notes' => $payrollPeriod->notes,
            ],
            'items' => $items,
            'extraColumns' => $this->tableColumns->visibleColumns('payroll'),
            'tableSort' => [
                'field' => $sortField,
                'direction' => $sortDirection,
            ],
        ]);
    }

    public function regenerate(
        PayrollPeriod $payrollPeriod,
        PayrollService $payrollService,
    ): RedirectResponse {
        Gate::authorize('manage-payroll');

        try {
            $payrollService->regenerateDraftPeriod($payrollPeriod);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Payroll dihitung ulang',
            'message' => 'Bonus, potongan, THR, attendance, BPJS, dan pajak sudah disinkronkan.',
        ]);
    }

    public function process(Request $request, PayrollPeriod $payrollPeriod, PayrollService $payrollService): RedirectResponse
    {
        Gate::authorize('manage-payroll');

        try {
            $payrollService->markProcessed($payrollPeriod, $request->user());
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Payroll diproses',
            'message' => 'Periode payroll siap dibayarkan.',
        ]);
    }

    public function markPaid(PayrollPeriod $payrollPeriod, PayrollService $payrollService): RedirectResponse
    {
        Gate::authorize('manage-payroll');

        try {
            $payrollService->markPaid($payrollPeriod);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Payroll dibayar',
            'message' => 'Periode payroll telah ditandai sebagai dibayar.',
        ]);
    }

    public function destroy(PayrollPeriod $payrollPeriod): RedirectResponse
    {
        Gate::authorize('manage-payroll');

        if ($payrollPeriod->status !== 'draft') {
            return back()->withErrors(['status' => 'Hanya periode draft yang dapat dihapus.']);
        }

        $payrollPeriod->delete();

        return redirect()
            ->route('admin.payroll.index')
            ->with('toast', [
                'type' => 'success',
                'title' => 'Periode dihapus',
                'message' => 'Periode payroll draft berhasil dihapus.',
            ]);
    }
}
