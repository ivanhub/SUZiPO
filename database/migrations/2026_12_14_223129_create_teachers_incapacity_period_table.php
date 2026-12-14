<?php
// database/migrations/xxxx_create_teachers_incapacity_period_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teachers_incapacity_period', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')
                  ->constrained('requests_teachers')
                  ->cascadeOnDelete();
            $table->date('date_start')->nullable();
            $table->date('date_end')->nullable();
            $table->string('absence_type', 50)->default('больничный'); // больничный / отпуск
            $table->timestamps();
            
            $table->index('teacher_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teachers_incapacity_period');
    }
};