<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('karyawan_id')->constrained('karyawans')->cascadeOnDelete();
            $table->string('type', 30)->index();
            $table->string('original_name');
            $table->string('path');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('source', 30)->default('applicant');
            $table->unsignedBigInteger('source_file_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['karyawan_id', 'source_file_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_files');
    }
};
