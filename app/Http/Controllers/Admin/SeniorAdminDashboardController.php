<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Payroll\AuditLogCenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SeniorAdminDashboardController extends Controller
{
    public function index(
        Request $request,
        AuditLogCenter $auditCenter,
    ): Response {
        Gate::authorize('access-senior-admin-dashboard');
        $audit = $auditCenter->build($request);

        return Inertia::render('SeniorAdmin/Dashboard', [
            'roleName' => $request->user()?->assignedRole?->name ?? 'Senior Admin',
            'today' => now()->locale('id')->translatedFormat('d M Y'),
            'auditLogs' => $audit['logs'],
            'auditFilters' => $audit['filters'],
            'auditEventOptions' => $audit['eventOptions'],
            'auditCategoryOptions' => $audit['categoryOptions'],
        ]);
    }
}
