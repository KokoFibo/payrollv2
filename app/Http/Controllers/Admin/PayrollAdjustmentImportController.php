<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Payroll\PayrollAdjustmentImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class PayrollAdjustmentImportController extends Controller
{
    public function preview(
        PayrollAdjustmentImportService $importService,
    ): JsonResponse {
        Gate::authorize('access-developer-settings');

        try {
            return response()->json($importService->preview());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => $exception->getMessage(),
            ], 500);
        }
    }

    public function store(
        Request $request,
        PayrollAdjustmentImportService $importService,
    ): RedirectResponse {
        Gate::authorize('access-developer-settings');

        try {
            $result = $importService->import($request->user());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'payroll_adjustment_import' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'payroll_adjustment_import' => 'Import bonus/potongan gagal diproses.',
            ]);
        }

        return redirect()
            ->route('admin.developer-settings.index', [
                'section' => 'payroll-adjustment-import',
            ])
            ->with('payroll_adjustment_import_result', $result)
            ->with('toast', [
                'type' => 'success',
                'title' => 'Bonus & potongan diimpor',
                'message' => "{$result['created']} transaksi dibuat, "
                    ."{$result['updated']} diperbarui, dan "
                    ."{$result['unchanged']} tidak berubah.",
            ]);
    }
}
