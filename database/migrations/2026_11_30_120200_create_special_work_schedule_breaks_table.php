<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('special_work_schedule_breaks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('special_work_schedule_id')
                ->constrained('special_work_schedules')
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('sequence');
            $table->time('break_out');
            $table->time('break_in');
            $table->unsignedTinyInteger('break_out_day_offset')->default(0);
            $table->unsignedTinyInteger('break_in_day_offset')->default(0);
            $table->timestamps();

            $table->unique(
                ['special_work_schedule_id', 'sequence'],
                'special_work_schedule_breaks_sequence_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('special_work_schedule_breaks');
    }
};
