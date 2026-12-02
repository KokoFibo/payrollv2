<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveLeaveRequestRequest;
use App\Models\LeaveRequest;
use App\Support\Attendance\LeaveAttachmentStorage;
use App\Support\Attendance\LeaveRequestService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LeaveRequestController extends Controller
{
    public function index(
        Request $request,
        LeaveAttachmentStorage $attachments,
    ): Response {
        Gate::authorize('manage-payroll');

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'type' => trim((string) $request->query('type', '')),
        ];
        $leaveRequests = LeaveRequest::query()
            ->with([
                'karyawan:id,nip,nama,company_id,department_id,jabatan_id',
                'karyawan.company:id,name',
                'karyawan.department:id,name',
                'karyawan.jabatan:id,name',
                'createdBy:id,name',
            ])
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $query->whereHas('karyawan', function ($query) use ($filters): void {
                    $query->where('nama', 'like', "%{$filters['search']}%")
                        ->orWhere('nip', 'like', "%{$filters['search']}%");
                });
            })
            ->when($filters['type'] !== '', fn ($query) => $query->where('type', $filters['type']))
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (LeaveRequest $leaveRequest): array => [
                'id' => $leaveRequest->id,
                'employee' => [
                    'id' => $leaveRequest->karyawan_id,
                    'nip' => $leaveRequest->karyawan?->nip,
                    'name' => $leaveRequest->karyawan?->nama,
                    'company' => $leaveRequest->karyawan?->company?->name,
                    'department' => $leaveRequest->karyawan?->department?->name,
                    'position' => $leaveRequest->karyawan?->jabatan?->name,
                ],
                'type' => $leaveRequest->type,
                'type_label' => LeaveRequest::TYPES[$leaveRequest->type] ?? $leaveRequest->type,
                'starts_on' => $leaveRequest->starts_on->toDateString(),
                'ends_on' => $leaveRequest->ends_on->toDateString(),
                'total_days' => $leaveRequest->total_days,
                'reason' => $leaveRequest->reason,
                'notes' => $leaveRequest->notes,
                'attachment_name' => $leaveRequest->attachment_name,
                'attachment_url' => $attachments->url($leaveRequest->attachment_path),
                'created_by' => $leaveRequest->createdBy?->name,
                'created_at' => $leaveRequest->created_at?->toIso8601String(),
            ]);

        return Inertia::render('LeaveRequestIndex', [
            'leaveRequests' => $leaveRequests,
            'filters' => $filters,
            'types' => collect(LeaveRequest::TYPES)
                ->map(fn (string $label, string $value): array => compact('value', 'label'))
                ->values()
                ->all(),
            'canManage' => $request->user()->can('manage-leave-requests'),
        ]);
    }

    public function store(
        SaveLeaveRequestRequest $request,
        LeaveRequestService $service,
    ): RedirectResponse {
        $leaveRequest = $service->create(
            $request->validated(),
            $request->file('attachment'),
            $request->user(),
        );

        return redirect()
            ->route('admin.leave-requests.index')
            ->with('toast', [
                'type' => 'success',
                'title' => 'Pengajuan disimpan',
                'message' => "{$leaveRequest->total_days} hari kerja dicatat untuk {$leaveRequest->karyawan->nama}.",
            ]);
    }

    public function update(
        SaveLeaveRequestRequest $request,
        LeaveRequest $leaveRequest,
        LeaveRequestService $service,
    ): RedirectResponse {
        $service->update(
            $leaveRequest,
            $request->validated(),
            $request->file('attachment'),
            $request->user(),
        );

        return redirect()
            ->route('admin.leave-requests.index')
            ->with('toast', [
                'type' => 'success',
                'title' => 'Pengajuan diperbarui',
                'message' => 'Pengajuan dan attendance terkait telah disinkronkan.',
            ]);
    }

    public function destroy(
        LeaveRequest $leaveRequest,
        LeaveRequestService $service,
    ): RedirectResponse {
        Gate::authorize('manage-leave-requests');
        $service->delete($leaveRequest);

        return redirect()
            ->route('admin.leave-requests.index')
            ->with('toast', [
                'type' => 'success',
                'title' => 'Pengajuan dihapus',
                'message' => 'Pengajuan dan attendance terkait telah dihapus.',
            ]);
    }
}
