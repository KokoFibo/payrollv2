<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('applicant')->hasTable('applicantdatas')) {
            return;
        }

        Schema::connection('applicant')->table('applicantdatas', function (Blueprint $table): void {
            if (! Schema::connection('applicant')->hasColumn('applicantdatas', 'recruitment_status')) {
                $table->string('recruitment_status', 30)->default('applied')->after('status')->index();
            }
        });
    }

    public function down(): void
    {
        if (
            ! Schema::connection('applicant')->hasTable('applicantdatas')
            || ! Schema::connection('applicant')->hasColumn('applicantdatas', 'recruitment_status')
        ) {
            return;
        }

        Schema::connection('applicant')->table('applicantdatas', function (Blueprint $table): void {
            $table->dropColumn('recruitment_status');
        });
    }
};
