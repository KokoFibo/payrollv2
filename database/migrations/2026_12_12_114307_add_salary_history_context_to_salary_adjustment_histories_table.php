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
        Schema::table('salary_adjustment_histories', function (Blueprint $table): void {
            $table->string('payroll_method', 16)->nullable()->after('period_month');
            $table->date('effective_on')->nullable()->after('payroll_method');
            $table->string('legacy_source_table', 64)->nullable()->after('raw_data');
            $table->unsignedBigInteger('legacy_payroll_id')->nullable()->after('legacy_source_table');

            $table->index(['karyawan_id', 'effective_on']);
            $table->unique(
                ['legacy_source_table', 'legacy_payroll_id'],
                'salary_history_legacy_source_unique',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('salary_adjustment_histories', function (Blueprint $table): void {
            $table->dropUnique('salary_history_legacy_source_unique');
            $table->dropIndex(['karyawan_id', 'effective_on']);
            $table->dropColumn([
                'payroll_method',
                'effective_on',
                'legacy_source_table',
                'legacy_payroll_id',
            ]);
        });
    }
};
