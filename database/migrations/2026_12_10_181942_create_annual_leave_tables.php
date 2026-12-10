<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('annual_leave_policies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->decimal('entitlement_days', 5, 1);
            $table->decimal('carry_over_max_days', 5, 1)->default(0);
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('employee_leave_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('karyawan_id')->constrained('karyawans')->cascadeOnDelete();
            $table->foreignId('annual_leave_policy_id')->constrained('annual_leave_policies')->restrictOnDelete();
            $table->unsignedSmallInteger('year');
            $table->decimal('entitlement_days', 5, 1);
            $table->decimal('carry_over_days', 5, 1)->default(0);
            $table->decimal('adjustment_days', 6, 1)->default(0);
            $table->decimal('used_days', 6, 1)->default(0);
            $table->decimal('reserved_days', 6, 1)->default(0);
            $table->timestamps();

            $table->unique(['karyawan_id', 'year']);
            $table->index(['year', 'annual_leave_policy_id']);
        });

        Schema::create('leave_balance_adjustments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_leave_balance_id')
                ->constrained('employee_leave_balances')
                ->cascadeOnDelete();
            $table->decimal('days', 6, 1);
            $table->string('reason', 500);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('leave_request_leave_usages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('leave_request_id')->constrained('leave_requests')->cascadeOnDelete();
            $table->foreignId('employee_leave_balance_id')
                ->constrained('employee_leave_balances')
                ->restrictOnDelete();
            $table->decimal('days', 5, 1);
            $table->timestamps();

            $table->unique(
                ['leave_request_id', 'employee_leave_balance_id'],
                'leave_request_balance_unique',
            );
        });

        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->boolean('use_annual_leave')->default(false);
            $table->decimal('annual_leave_days', 5, 1)->default(0);
            $table->decimal('unpaid_absence_days', 5, 1)->default(0);
            $table->string('payroll_status', 16)->default('unpaid');
            $table->unsignedSmallInteger('balance_year')->nullable();
        });

        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->boolean('is_paid_absence')->default(false);
        });

        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->decimal('annual_leave_days', 5, 1)->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payroll_items', function (Blueprint $table): void {
            $table->dropColumn('annual_leave_days');
        });
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->dropColumn([
                'use_annual_leave',
                'annual_leave_days',
                'unpaid_absence_days',
                'payroll_status',
                'balance_year',
            ]);
        });
        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->dropColumn('is_paid_absence');
        });
        Schema::dropIfExists('leave_request_leave_usages');
        Schema::dropIfExists('leave_balance_adjustments');
        Schema::dropIfExists('employee_leave_balances');
        Schema::dropIfExists('annual_leave_policies');
    }
};
