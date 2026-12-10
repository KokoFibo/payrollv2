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
        Schema::create('tax_ter_rates', function (Blueprint $table) {
            $table->id();
            $table->char('ter_category', 1);
            $table->unsignedBigInteger('lower_bound');
            $table->unsignedBigInteger('upper_bound');
            $table->decimal('rate', 5, 2);
            $table->timestamps();

            $table->unique(['ter_category', 'lower_bound', 'upper_bound'], 'tax_ter_rate_range_unique');
            $table->index(['ter_category', 'upper_bound']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_ter_rates');
    }
};
