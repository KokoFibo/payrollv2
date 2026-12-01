<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('regular_work_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('directorate_id')->nullable()->constrained('directorates')->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('schedule_profile', 32)->nullable();
            $table->string('day_type', 32);
            $table->string('shift', 16);
            $table->time('check_in');
            $table->time('check_out');
            $table->unsignedTinyInteger('check_out_day_offset')->default(0);
            $table->decimal('standard_work_hours', 4, 1)->default(8);
            $table->unsignedTinyInteger('expected_punch_count')->default(4);
            $table->time('overtime_starts_at')->nullable();
            $table->time('overtime_ends_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
            $table->index(
                ['schedule_profile', 'day_type', 'shift'],
                'regular_work_schedules_scope_index',
            );
            $table->index(
                ['company_id', 'directorate_id', 'department_id', 'starts_on', 'ends_on'],
                'regular_work_schedules_scope_dates_index',
            );
        });

        Schema::create('regular_work_schedule_breaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('regular_work_schedule_id')
                ->constrained('regular_work_schedules')
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->time('break_out');
            $table->time('break_in');
            $table->unsignedTinyInteger('break_out_day_offset')->default(0);
            $table->unsignedTinyInteger('break_in_day_offset')->default(0);
            $table->timestamps();

            $table->unique(
                ['regular_work_schedule_id', 'sequence'],
                'regular_work_schedule_breaks_sequence_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('regular_work_schedule_breaks');
        Schema::dropIfExists('regular_work_schedules');
    }
};
