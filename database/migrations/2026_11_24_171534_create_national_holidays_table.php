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
        Schema::create('national_holidays', function (Blueprint $table) {
            $table->id();
            $table->char('country_code', 2)->default('ID');
            $table->string('name', 150)->nullable();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedSmallInteger('total_days')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('source', 150)->nullable();
            $table->text('source_url')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
            $table->index(
                ['country_code', 'year', 'is_active'],
                'national_holidays_calendar_lookup',
            );
            $table->unique(
                ['country_code', 'starts_on', 'ends_on', 'name'],
                'national_holidays_identity_unique',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('national_holidays');
    }
};
