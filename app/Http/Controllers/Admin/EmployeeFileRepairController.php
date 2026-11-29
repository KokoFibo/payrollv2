<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Payroll\EmployeeFileRepairService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class EmployeeFileRepairController extends Controller
{
    public function preview(EmployeeFileRepairService $repair): JsonResponse
    {
        Gate::authorize('access-developer-settings');

        try {
            return response()->json($repair->preview());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage()], 500);
        }
    }

    public function storage(EmployeeFileRepairService $repair): JsonResponse
    {
        Gate::authorize('access-developer-settings');

        try {
            return response()->json($repair->diagnoseStorage());
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'S3 tidak dapat diperiksa: '.$exception->getMessage(),
            ], 500);
        }
    }

    public function repair(
        Request $request,
        EmployeeFileRepairService $repair,
    ): RedirectResponse {
        Gate::authorize('access-developer-settings');

        try {
            $result = $repair->repair($request->user());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages([
                'employee_file_repair' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages([
                'employee_file_repair' => 'Perbaikan mapping dokumen gagal diproses.',
            ]);
        }

        return redirect()
            ->route('admin.developer-settings.index', [
                'section' => 'employee-file-repair',
            ])
            ->with('employee_file_repair_result', $result)
            ->with('toast', [
                'type' => 'success',
                'title' => 'Mapping dokumen diperbaiki',
                'message' => "{$result['repaired']} dokumen dihubungkan ke karyawan yang benar.",
            ]);
    }
}
