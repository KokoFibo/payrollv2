<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_visibility_settings', function (Blueprint $table) {
            $table->boolean('attendance_manual_hours_enabled')
                ->default(false)
                ->after('attendance_tolerance_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('admin_visibility_settings', function (Blueprint $table) {
            $table->dropColumn('attendance_manual_hours_enabled');
        });
    }
};
