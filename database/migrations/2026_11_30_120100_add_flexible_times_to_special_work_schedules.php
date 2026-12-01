<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('special_work_schedules', function (Blueprint $table) {
            $table->time('overtime_starts_at')->nullable()->after('expected_punch_count');
            $table->time('overtime_ends_at')->nullable()->after('overtime_starts_at');
        });
    }

    public function down(): void
    {
        Schema::table('special_work_schedules', function (Blueprint $table) {
            $table->dropColumn(['overtime_starts_at', 'overtime_ends_at']);
        });
    }
};
