<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SavePayrollVariableRequest;
use App\Models\PayrollVariable;
use App\Support\Payroll\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class PayrollVariableController extends Controller
{
    public function store(SavePayrollVariableRequest $request): RedirectResponse
    {
        Gate::authorize('manage-payroll');

        PayrollVariable::query()->create($request->validated());

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Nama variable ditambahkan',
            'message' => 'Nama baru tersedia pada pilihan bonus dan potongan.',
        ]);
    }

    public function update(
        SavePayrollVariableRequest $request,
        PayrollVariable $payrollVariable,
        PayrollService $payrollService,
    ): RedirectResponse {
        Gate::authorize('manage-payroll');

        DB::transaction(function () use ($request, $payrollVariable, $payrollService): void {
            $payrollVariable->update($request->validated());
            $payrollVariable->adjustments()->update([
                'type' => $payrollVariable->type,
                'name' => $payrollVariable->name,
            ]);
            $payrollService->refreshDraftPeriods();
        });

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Nama variable diperbarui',
            'message' => 'Transaksi terkait dan payroll draft sudah disinkronkan.',
        ]);
    }

    public function destroy(PayrollVariable $payrollVariable): RedirectResponse
    {
        Gate::authorize('manage-payroll');

        if ($payrollVariable->adjustments()->exists()) {
            return back()->withErrors([
                'variable' => 'Nama variable masih dipakai transaksi. Hapus transaksinya terlebih dahulu atau gunakan nama lain saat mengedit.',
            ]);
        }

        $payrollVariable->delete();

        return back()->with('toast', [
            'type' => 'success',
            'title' => 'Nama variable dihapus',
            'message' => 'Nama tersebut tidak lagi muncul pada pilihan.',
        ]);
    }
}
