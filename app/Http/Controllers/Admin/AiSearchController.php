<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AiSearchRequest;
use App\Models\Karyawan;
use App\Support\AiSearch\AiSearchExcelExporter;
use App\Support\AiSearch\AiSearchQueryService;
use App\Support\AiSearch\AiSearchSchema;
use App\Support\AiSearch\GeminiQueryPlanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AiSearchController extends Controller
{
    public function searchEmployee(
        AiSearchRequest $request,
        GeminiQueryPlanner $planner,
        AiSearchQueryService $queryService,
    ): JsonResponse {
        Gate::authorize('viewAny', Karyawan::class);

        return $this->search($request, $planner, $queryService, AiSearchSchema::Employee);
    }

    public function searchAttendance(
        AiSearchRequest $request,
        GeminiQueryPlanner $planner,
        AiSearchQueryService $queryService,
    ): JsonResponse {
        Gate::authorize('manage-payroll');

        return $this->search($request, $planner, $queryService, AiSearchSchema::Attendance);
    }

    public function exportEmployee(
        Request $request,
        AiSearchQueryService $queryService,
        AiSearchExcelExporter $exporter,
    ): BinaryFileResponse {
        Gate::authorize('viewAny', Karyawan::class);

        return $this->export($request, $queryService, $exporter, AiSearchSchema::Employee);
    }

    public function exportAttendance(
        Request $request,
        AiSearchQueryService $queryService,
        AiSearchExcelExporter $exporter,
    ): BinaryFileResponse {
        Gate::authorize('manage-payroll');

        return $this->export($request, $queryService, $exporter, AiSearchSchema::Attendance);
    }

    private function search(
        AiSearchRequest $request,
        GeminiQueryPlanner $planner,
        AiSearchQueryService $queryService,
        string $scope,
    ): JsonResponse {
        $validated = $request->validated();
        $user = $request->user();
        $token = isset($validated['query_token'])
            ? (string) $validated['query_token']
            : null;
        $cached = $token === null
            ? null
            : Cache::get($this->cacheKey($scope, $user->id, $token));

        if ($token !== null && ! is_array($cached)) {
            throw ValidationException::withMessages([
                'query_token' => 'Query AI sudah kedaluwarsa. Jalankan pencarian ulang.',
            ]);
        }

        $prompt = is_array($cached)
            ? (string) $cached['prompt']
            : trim((string) $validated['prompt']);
        $context = $scope === AiSearchSchema::Attendance
            ? ['attendance_date' => $validated['attendance_date'] ?? null]
            : [];
        $plan = is_array($cached)
            ? $cached['plan']
            : $planner->plan($scope, $prompt, $user, $context);
        $normalizedPlan = $queryService->normalizePlan($scope, $plan, $user);
        $token ??= (string) Str::uuid();
        Cache::put(
            $this->cacheKey($scope, $user->id, $token),
            ['prompt' => $prompt, 'plan' => $normalizedPlan],
            now()->addMinutes(20),
        );
        $result = $queryService->execute(
            scope: $scope,
            rawPlan: $normalizedPlan,
            user: $user,
            page: (int) ($validated['page'] ?? 1),
            perPage: (int) ($validated['per_page'] ?? 25),
        );

        return response()->json([
            ...$result,
            'prompt' => $prompt,
            'query_token' => $token,
        ]);
    }

    private function export(
        Request $request,
        AiSearchQueryService $queryService,
        AiSearchExcelExporter $exporter,
        string $scope,
    ): BinaryFileResponse {
        $validated = $request->validate([
            'query_token' => ['required', 'string', 'max:64'],
        ]);
        $user = $request->user();
        $cached = Cache::get($this->cacheKey(
            $scope,
            $user->id,
            $validated['query_token'],
        ));

        if (! is_array($cached)) {
            throw ValidationException::withMessages([
                'query_token' => 'Query AI sudah kedaluwarsa. Jalankan pencarian ulang.',
            ]);
        }

        $plan = $queryService->normalizePlan($scope, $cached['plan'], $user);
        $columns = $queryService->columnsForPlan($scope, $plan, $user);
        $filename = 'ai-search-'.$scope.'-'.now()->format('Ymd-His').'.xlsx';
        $path = $exporter->export(
            scope: $scope,
            columns: $columns,
            rows: $queryService->exportRows($scope, $plan, $user),
            filename: $filename,
        );

        return response()
            ->download($path, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    private function cacheKey(string $scope, int $userId, string $token): string
    {
        return "ai-search:{$scope}:{$userId}:{$token}";
    }
}
