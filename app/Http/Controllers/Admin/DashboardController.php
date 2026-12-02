<?php

namespace App\Http\Controllers\Admin;

use App\Enums\KaryawanStatus;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Directorate;
use App\Models\Karyawan;
use App\Models\PayrollPeriod;
use App\Support\DashboardMetricsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        DashboardMetricsService $metrics,
    ): Response {
        $canManagePayroll = $request->user()->can('manage-payroll');
        $month = $this->selectedMonth($request);

        $stats = [
            'employees' => 0,
            'activeEmployees' => 0,
            'departments' => 0,
            'directorates' => 0,
            'payrollTotal' => 0,
            'attendanceToday' => 0,
            'attendanceLateToday' => 0,
            'payrollPeriods' => 0,
            'latestPayrollNet' => 0,
            'halfDayEmployees' => 0,
            'halfDayRecords' => 0,
        ];
        $recentPayrollPeriods = [];
        $education = [
            'total' => 0,
            'items' => [],
        ];
        $turnover = [
            'items' => [],
            'totals' => [
                'opening' => 0,
                'joined' => 0,
                'left' => 0,
                'closing' => 0,
                'turnover_rate' => 0.0,
            ],
        ];
        $halfDayAttendance = [
            'record_count' => 0,
            'employee_count' => 0,
            'threshold_hours' => 8,
            'records' => [],
        ];
        $bankAccountAudit = [
            'missing_count' => 0,
            'duplicate_employee_count' => 0,
            'invalid_bri_count' => 0,
            'affected_employee_count' => 0,
            'employees' => [],
        ];

        if ($canManagePayroll) {
            $education = $metrics->educationDistribution();
            $turnover = $metrics->turnoverByCompany($month);
            $halfDayAttendance = $metrics->halfDayAttendance($month);
            $bankAccountAudit = $metrics->bankAccountAudit();
            $stats = [
                'employees' => Karyawan::query()->count(),
                'activeEmployees' => Karyawan::query()
                    ->whereIn('status_karyawan', KaryawanStatus::valuesForFilter('active'))
                    ->count(),
                'departments' => Department::query()->count(),
                'directorates' => Directorate::query()->count(),
                'payrollTotal' => (int) Karyawan::query()
                    ->whereIn('status_karyawan', KaryawanStatus::valuesForFilter('active'))
                    ->sum('gaji_pokok'),
                'attendanceToday' => AttendanceRecord::query()
                    ->whereDate('attendance_date', today())
                    ->whereIn('status', ['present', 'late', 'remote'])
                    ->count(),
                'attendanceLateToday' => AttendanceRecord::query()
                    ->whereDate('attendance_date', today())
                    ->where('status', 'late')
                    ->count(),
                'payrollPeriods' => PayrollPeriod::query()->count(),
                'latestPayrollNet' => (int) (PayrollPeriod::query()
                    ->whereIn('status', ['processed', 'paid'])
                    ->latest('pay_date')
                    ->value('total_net') ?? 0),
                'halfDayEmployees' => $halfDayAttendance['employee_count'],
                'halfDayRecords' => $halfDayAttendance['record_count'],
            ];
            $recentPayrollPeriods = PayrollPeriod::query()
                ->latest('start_date')
                ->limit(5)
                ->get(['id', 'name', 'status', 'pay_date', 'total_net'])
                ->map(fn (PayrollPeriod $period): array => [
                    'id' => $period->id,
                    'name' => $period->name,
                    'status' => $period->status,
                    'pay_date' => $period->pay_date->format('d/m/Y'),
                    'total_net' => $period->total_net,
                ])
                ->all();
        }

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'recentPayrollPeriods' => $recentPayrollPeriods,
            'today' => now()->locale('id')->translatedFormat('d M Y'),
            'dashboardMonth' => [
                'value' => $month->format('Y-m'),
                'label' => $month->locale('id')->translatedFormat('F Y'),
            ],
            'educationStats' => $education,
            'turnoverByCompany' => $turnover,
            'halfDayAttendance' => $halfDayAttendance,
            'bankAccountAudit' => $bankAccountAudit,
            'permissions' => [
                'superAdmin' => $request->user()->can('access-super-admin-dashboard'),
                'managePayroll' => $canManagePayroll,
                'developer' => $request->user()->can('access-developer-settings'),
            ],
        ]);
    }

    private function selectedMonth(Request $request): CarbonImmutable
    {
        $value = trim((string) $request->query('month', ''));

        if ($value !== '') {
            try {
                $month = CarbonImmutable::createFromFormat('!Y-m', $value);

                if ($month !== false && $month->format('Y-m') === $value) {
                    return $month->startOfMonth();
                }
            } catch (Throwable) {
                //
            }
        }

        return CarbonImmutable::now()->startOfMonth();
    }
}
