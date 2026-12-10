<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_periods', function (Blueprint $table): void {
            $table->char('period_month', 7)->nullable()->index();
            $table->unsignedBigInteger('total_employer_cost')->default(0);
            $table->unsignedBigInteger('total_company_cost')->default(0);
        });

        DB::table('payroll_periods')
            ->whereNull('period_month')
            ->update([
                'period_month' => DB::raw("DATE_FORMAT(start_date, '%Y-%m')"),
            ]);

        Schema::table('payroll_adjustments', function (Blueprint $table): void {
            $table->char('payout_period', 7)->nullable()->index();
            $table->string('source_type', 32)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_field', 64)->nullable();

            $table->unique(
                ['source_type', 'source_id', 'source_field'],
                'payroll_adjustment_source_unique',
            );
        });

        Schema::table('payroll_adjustment_applications', function (Blueprint $table): void {
            $table->string('application_key', 100)->nullable();
            $table->unique(
                ['payroll_adjustment_id', 'application_key'],
                'payroll_adjustment_application_key_unique',
            );
        });

        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('employee_nip')->nullable()->index();
            $table->string('employee_name')->nullable();
            $table->string('employment_status', 32)->nullable();
            $table->string('payroll_method', 16)->nullable();
            $table->string('outsource_type', 16)->nullable();
            $table->string('bank_name')->nullable();
            $table->text('bank_account')->nullable();
            $table->string('company_name')->nullable();
            $table->string('directorate_name')->nullable();
            $table->string('department_name')->nullable();
            $table->string('position_name')->nullable();

            $table->decimal('work_days', 5, 1)->default(0);
            $table->decimal('paid_leave_days', 5, 1)->default(0);
            $table->decimal('unpaid_leave_days', 5, 1)->default(0);
            $table->decimal('worked_hours', 6, 1)->default(0);
            $table->decimal('overtime_hours', 6, 1)->default(0);
            $table->decimal('holiday_worked_hours', 6, 1)->default(0);
            $table->decimal('holiday_overtime_hours', 6, 1)->default(0);
            $table->decimal('night_shift_units', 6, 1)->default(0);
            $table->unsignedInteger('late_penalty_hours')->default(0);
            $table->unsignedInteger('missing_punch_count')->default(0);

            $table->decimal('daily_salary_rate', 15, 2)->default(0);
            $table->decimal('hourly_salary_rate', 15, 2)->default(0);
            $table->decimal('overtime_rate', 15, 2)->default(0);
            $table->decimal('night_shift_rate', 15, 2)->default(0);

            $table->unsignedBigInteger('regular_work_salary')->default(0);
            $table->unsignedBigInteger('holiday_work_salary')->default(0);
            $table->unsignedBigInteger('holiday_overtime_salary')->default(0);
            $table->unsignedBigInteger('position_allowance')->default(0);
            $table->unsignedBigInteger('language_allowance')->default(0);
            $table->unsignedBigInteger('skill_allowance')->default(0);
            $table->unsignedBigInteger('saturday_overtime_allowance')->default(0);
            $table->unsignedBigInteger('tenure_allowance')->default(0);
            $table->unsignedBigInteger('housing_allowance')->default(0);

            $table->unsignedBigInteger('employee_jht')->default(0);
            $table->unsignedBigInteger('employee_jp')->default(0);
            $table->unsignedBigInteger('employee_health')->default(0);
            $table->unsignedBigInteger('dependent_health')->default(0);
            $table->unsignedBigInteger('bpjs_employee')->default(0);
            $table->unsignedBigInteger('bpjs_adjustment')->default(0);
            $table->unsignedBigInteger('company_jht')->default(0);
            $table->unsignedBigInteger('company_jp')->default(0);
            $table->unsignedBigInteger('company_jkk')->default(0);
            $table->unsignedBigInteger('company_jkm')->default(0);
            $table->unsignedBigInteger('company_health')->default(0);
            $table->unsignedBigInteger('employer_cost_total')->default(0);

            $table->unsignedBigInteger('taxable_income')->default(0);
            $table->string('ptkp_code', 16)->nullable();
            $table->char('ter_category', 1)->nullable();
            $table->decimal('ter_rate', 5, 2)->default(0);
            $table->unsignedBigInteger('pph21')->default(0);
            $table->string('tax_status', 32)->nullable();

            $table->unsignedBigInteger('missing_punch_penalty')->default(0);
            $table->unsignedBigInteger('prf_salary')->default(0);
            $table->unsignedBigInteger('core_cash')->default(0);
            $table->unsignedBigInteger('total_company_cost')->default(0);
            $table->json('calculation_breakdown')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->dropColumn([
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
                'total_company_cost',
                'calculation_breakdown',
            ]);
        });

        Schema::table('payroll_adjustment_applications', function (Blueprint $table): void {
            $table->dropUnique('payroll_adjustment_application_key_unique');
            $table->dropColumn('application_key');
        });

        Schema::table('payroll_adjustments', function (Blueprint $table): void {
            $table->dropUnique('payroll_adjustment_source_unique');
            $table->dropColumn(['payout_period', 'source_type', 'source_id', 'source_field']);
        });

        Schema::table('payroll_periods', function (Blueprint $table): void {
            $table->dropColumn(['period_month', 'total_employer_cost', 'total_company_cost']);
        });
    }
};
