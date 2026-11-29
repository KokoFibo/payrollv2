<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_variables', function (Blueprint $table) {
            $table->id();
            $table->string('type', 16);
            $table->string('name', 100);
            $table->timestamps();

            $table->unique(['type', 'name']);
            $table->index(['type', 'name']);
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('karyawan_id')->constrained('karyawans')->cascadeOnDelete();
            $table->foreignId('payroll_variable_id')
                ->constrained('payroll_variables')
                ->restrictOnDelete();
            $table->string('type', 16);
            $table->string('name', 100);
            $table->unsignedBigInteger('amount');
            $table->string('schedule_type', 16);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['karyawan_id', 'is_active']);
            $table->index(['type', 'is_active']);
            $table->index(['start_date', 'end_date']);
        });

        Schema::create('payroll_adjustment_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_adjustment_id')
                ->constrained('payroll_adjustments')
                ->restrictOnDelete();
            $table->foreignId('payroll_period_id')
                ->constrained('payroll_periods')
                ->cascadeOnDelete();
            $table->foreignId('karyawan_id')->constrained('karyawans')->cascadeOnDelete();
            $table->char('period_month', 7);
            $table->string('type', 16);
            $table->string('name', 100);
            $table->unsignedBigInteger('amount');
            $table->timestamp('applied_at');
            $table->timestamps();

            $table->unique(
                ['payroll_adjustment_id', 'period_month'],
                'payroll_adjustment_once_per_month_unique',
            );
            $table->index(
                ['payroll_period_id', 'karyawan_id'],
                'payroll_adjustment_app_period_employee_index',
            );
            $table->index(
                ['period_month', 'type'],
                'payroll_adjustment_app_month_type_index',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_adjustment_applications');
        Schema::dropIfExists('payroll_adjustments');
        Schema::dropIfExists('payroll_variables');
    }
};
