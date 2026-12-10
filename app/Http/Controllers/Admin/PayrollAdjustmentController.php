<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavePayrollAdjustmentRequest;
use App\Models\PayrollAdjustment;
use App\Models\PayrollAdjustmentApplication;
use App\Models\PayrollPeriod;
use App\Models\PayrollVariable;
use App\Support\Payroll\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PayrollAdjustmentController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('manage-payroll');

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'type' => (string) $request->query('type', ''),
            'schedule_type' => (string) $request->query('schedule_type', ''),
            'status' => (string) $request->query('status', ''),
        ];

        $adjustments = PayrollAdjustment::query()
            ->with(['karyawan:id,nip,nama', 'variable:id,type,name'])
            ->withCount('applications')
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $query->where(function ($query) use ($filters): void {
                    $query->where('name', 'like', "%{$filters['search']}%")
                        ->orWhereHas('karyawan', function ($query) use ($filters): void {
                            $query->where('nip', 'like', "%{$filters['search']}%")
                                ->orWhere('nama', 'like', "%{$filters['search']}%");
                        });
                });
            })
            ->when($filters['type'] !== '', fn ($query) => $query->where('type', $filters['type']))
            ->when(
                $filters['schedule_type'] !== '',
                fn ($query) => $query->where('schedule_type', $filters['schedule_type']),
            )
            ->when($filters['status'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->orderByDesc('is_active')
            ->orderBy('start_date')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (PayrollAdjustment $adjustment): array => [
                'id' => $adjustment->id,
                'employee' => [
                    'id' => $adjustment->karyawan->id,
                    'nip' => $adjustment->karyawan->nip,
                    'name' => $adjustment->karyawan->nama,
                ],
                'payroll_variable_id' => $adjustment->payroll_variable_id,
                'type' => $adjustment->type,
                'type_label' => PayrollAdjustment::TYPES[$adjustment->type] ?? $adjustment->type,
                'name' => $adjustment->name,
                'amount' => $adjustment->amount,
                'schedule_type' => $adjustment->schedule_type,
                'schedule_label' => PayrollAdjustment::SCHEDULES[$adjustment->schedule_type] ?? $adjustment->schedule_type,
                'start_date' => $adjustment->start_date->toDateString(),
                'end_date' => $adjustment->end_date?->toDateString(),
                'is_active' => $adjustment->is_active,
                'notes' => $adjustment->notes,
                'applications_count' => $adjustment->applications_count,
            ]);

        $draftPeriodCount = PayrollPeriod::query()->where('status', 'draft')->count();

        return Inertia::render('PayrollAdjustments/Index', [
            'adjustments' => $adjustments,
            'filters' => $filters,
            'stats' => [
                'active' => PayrollAdjustment::query()->where('is_active', true)->count(),
                'oneTime' => PayrollAdjustment::query()
                    ->where('is_active', true)
                    ->where('schedule_type', 'one_time')
                    ->count(),
                'recurring' => PayrollAdjustment::query()
                    ->where('is_active', true)
                    ->where('schedule_type', 'recurring')
                    ->count(),
                'annual' => PayrollAdjustment::query()
                    ->where('is_active', true)
                    ->where('schedule_type', 'annual')
                    ->count(),
                'draftPeriods' => $draftPeriodCount,
            ],
            'options' => [
                'types' => collect(PayrollAdjustment::TYPES)
                    ->map(fn (string $label, string $value): array => compact('value', 'label'))
                    ->values(),
                'schedules' => collect(PayrollAdjustment::SCHEDULES)
                    ->map(fn (string $label, string $value): array => compact('value', 'label'))
                    ->values(),
            ],
            'variables' => PayrollVariable::query()
                ->orderBy('type')
                ->orderBy('name')
                ->get(['id', 'type', 'name'])
                ->map(fn (PayrollVariable $variable): array => [
                    'value' => $variable->id,
                    'type' => $variable->type,
                    'type_label' => PayrollAdjustment::TYPES[$variable->type] ?? $variable->type,
                    'name' => $variable->name,
                ])
                ->values(),
        ]);
    }

    public function store(
        SavePayrollAdjustmentRequest $request,
        PayrollService $payrollService,
    ): RedirectResponse {
        Gate::authorize('manage-payroll');

        $validated = $request->validated();
        $items = array_key_exists('items', $validated) ? $validated['items'] : [$validated];
        $variableIds = collect($items)->pluck('payroll_variable_id')->unique()->all();
        $variables = PayrollVariable::query()->whereIn('id', $variableIds)->get()->keyBy('id');

        DB::transaction(function () use ($validated, $items, $variables, $request, $payrollService): void {
            foreach ($items as $item) {
                $variable = $variables->get($item['payroll_variable_id']);
                PayrollAdjustment::query()->create([
                    ...$item,
                    'karyawan_id' => $validated['karyawan_id'],
                    'type' => $variable->type,
                    'name' => $variable->name,
                    'created_by' => $request->user()->id,
                    'updated_by' => $request->user()->id,
                ]);
            }

            $payrollService->refreshDraftPeriods();
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => count($items).' bonus/potongan ditambahkan',
            'message' => 'Seluruh baris tersimpan dan periode payroll draft sudah dihitung ulang.',
        ]);
    }

    public function update(
        SavePayrollAdjustmentRequest $request,
        PayrollAdjustment $payrollAdjustment,
        PayrollService $payrollService,
    ): RedirectResponse {
        Gate::authorize('manage-payroll');

        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request, $payrollAdjustment, $payrollService): void {
            $variable = PayrollVariable::query()->findOrFail($validated['payroll_variable_id']);
            $payrollAdjustment->update([
                ...$validated,
                'type' => $variable->type,
                'name' => $variable->name,
                'updated_by' => $request->user()->id,
            ]);

            $payrollService->refreshDraftPeriods();
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Variable diperbarui',
            'message' => 'Perubahan diterapkan ke periode payroll draft. Periode yang sudah diproses tetap historis.',
        ]);
    }

    public function toggle(
        PayrollAdjustment $payrollAdjustment,
        PayrollService $payrollService,
    ): RedirectResponse {
        Gate::authorize('manage-payroll');

        DB::transaction(function () use ($payrollAdjustment, $payrollService): void {
            $payrollAdjustment->update(['is_active' => ! $payrollAdjustment->is_active]);
            $payrollService->refreshDraftPeriods();
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => $payrollAdjustment->is_active ? 'Variable diaktifkan' : 'Variable dinonaktifkan',
            'message' => 'Periode payroll draft sudah disinkronkan.',
        ]);
    }

    public function destroy(
        PayrollAdjustment $payrollAdjustment,
        PayrollService $payrollService,
    ): RedirectResponse {
        Gate::authorize('manage-payroll');

        $usedByLockedPeriod = $payrollAdjustment->applications()
            ->whereHas('period', fn ($query) => $query->where('status', '!=', 'draft'))
            ->exists();

        if ($usedByLockedPeriod) {
            return back()->withErrors([
                'adjustment' => 'Variable sudah dipakai pada payroll yang diproses/dibayar. Nonaktifkan saja agar riwayat tetap utuh.',
            ]);
        }

        DB::transaction(function () use ($payrollAdjustment, $payrollService): void {
            PayrollAdjustmentApplication::query()
                ->where('payroll_adjustment_id', $payrollAdjustment->id)
                ->whereHas('period', fn ($query) => $query->where('status', 'draft'))
                ->delete();
            $payrollAdjustment->delete();
            $payrollService->refreshDraftPeriods();
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Variable dihapus',
            'message' => 'Periode payroll draft sudah dihitung ulang.',
        ]);
    }
}
