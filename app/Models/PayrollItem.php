<?php

namespace App\Models;

use App\Support\PayrollEmployeeScope;
use Database\Factories\PayrollItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'payroll_period_id',
    'karyawan_id',
    'employee_nip',
    'employee_name',
    'employment_status',
    'payroll_method',
    'outsource_type',
    'bank_name',
    'bank_account',
    'company_name',
    'directorate_name',
    'department_name',
    'position_name',
    'base_salary',
    'fixed_salary',
    'overtime_salary',
    'night_shift_salary',
    'allowances',
    'bonus',
    'thr_salary',
    'gross_salary',
    'work_days',
    'paid_leave_days',
    'unpaid_leave_days',
    'worked_hours',
    'overtime_hours',
    'holiday_worked_hours',
    'holiday_overtime_hours',
    'night_shift_units',
    'late_penalty_hours',
    'missing_punch_count',
    'daily_salary_rate',
    'hourly_salary_rate',
    'overtime_rate',
    'night_shift_rate',
    'regular_work_salary',
    'holiday_work_salary',
    'holiday_overtime_salary',
    'position_allowance',
    'language_allowance',
    'skill_allowance',
    'saturday_overtime_allowance',
    'tenure_allowance',
    'housing_allowance',
    'bpjs_deduction',
    'employee_jht',
    'employee_jp',
    'employee_health',
    'dependent_health',
    'bpjs_employee',
    'bpjs_adjustment',
    'company_jht',
    'company_jp',
    'company_jkk',
    'company_jkm',
    'company_health',
    'employer_cost_total',
    'taxable_income',
    'ptkp_code',
    'ter_category',
    'ter_rate',
    'pph21',
    'tax_status',
    'missing_punch_penalty',
    'prf_salary',
    'core_cash',
    'water_fee',
    'locker_fee',
    'penalty',
    'other_deduction',
    'total_deductions',
    'net_salary',
    'total_company_cost',
    'calculation_breakdown',
    'attendance_exempt',
    'attendance_exemption_id',
    'attendance_exempt_reason',
    'annual_leave_days',
])]
class PayrollItem extends Model
{
    /** @use HasFactory<PayrollItemFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'base_salary' => 'integer',
            'fixed_salary' => 'integer',
            'overtime_salary' => 'integer',
            'night_shift_salary' => 'integer',
            'allowances' => 'integer',
            'bonus' => 'integer',
            'thr_salary' => 'integer',
            'gross_salary' => 'integer',
            'bpjs_deduction' => 'integer',
            'water_fee' => 'integer',
            'locker_fee' => 'integer',
            'penalty' => 'integer',
            'other_deduction' => 'integer',
            'total_deductions' => 'integer',
            'net_salary' => 'integer',
            'employee_nip' => 'integer',
            'work_days' => 'decimal:1',
            'paid_leave_days' => 'decimal:1',
            'unpaid_leave_days' => 'decimal:1',
            'worked_hours' => 'decimal:1',
            'overtime_hours' => 'decimal:1',
            'holiday_worked_hours' => 'decimal:1',
            'holiday_overtime_hours' => 'decimal:1',
            'night_shift_units' => 'decimal:1',
            'daily_salary_rate' => 'decimal:2',
            'hourly_salary_rate' => 'decimal:2',
            'overtime_rate' => 'decimal:2',
            'night_shift_rate' => 'decimal:2',
            'ter_rate' => 'decimal:2',
            'calculation_breakdown' => 'array',
            'attendance_exempt' => 'boolean',
            'attendance_exemption_id' => 'integer',
            'annual_leave_days' => 'decimal:1',
        ];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(new PayrollEmployeeScope);
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class);
    }
}
