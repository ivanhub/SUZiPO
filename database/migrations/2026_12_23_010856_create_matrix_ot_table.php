<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('matrix_ot');
        
        Schema::create('matrix_ot', function (Blueprint $table) {
            $table->id();
            $table->integer('row_number')->nullable();
            $table->string('sro_education_type', 500)->nullable();
            $table->string('registry_number', 100)->nullable();
            $table->string('code', 50)->nullable();
            $table->text('additional_code')->nullable();
            $table->string('date_start')->nullable();
            $table->string('date_end')->nullable();
            $table->string('training_type', 500)->nullable();
            $table->text('program_name')->nullable();
            $table->string('rank', 100)->nullable();
            $table->text('full_name')->nullable();
            $table->string('education_form', 500)->nullable();
            $table->text('study_form')->nullable();
            $table->float('hours')->nullable();
            $table->float('fulltime_theory_hours')->nullable();
            $table->float('distance_theory_hours')->nullable();
            $table->float('industrial_practice_hours')->nullable();
            $table->float('fulltime_practice_hours')->nullable();
            $table->float('distance_practice_hours')->nullable();
            $table->decimal('cost_total', 12, 2)->nullable();
            $table->decimal('cost_fulltime_theory', 12, 2)->nullable();
            $table->decimal('cost_distance_theory', 12, 2)->nullable();
            $table->decimal('cost_industrial_practice', 12, 2)->nullable();
            $table->decimal('cost_fulltime_practice', 12, 2)->nullable();
            $table->decimal('cost_distance_practice', 12, 2)->nullable();
            $table->text('listener_category')->nullable();
            $table->string('group_size', 100)->nullable();
            $table->string('control_form', 300)->nullable();
            $table->string('commission_type', 100)->nullable();
            $table->string('document_type', 200)->nullable();
            $table->string('periodicity', 255)->nullable();
            $table->text('notes')->nullable();
            $table->string('uchi_pro', 300)->nullable();
            $table->string('info_system', 500)->nullable();
            $table->text('teacher_requirements')->nullable();
            $table->text('equipment')->nullable();
            $table->text('equipment_location')->nullable();
            $table->string('teacher_fio', 500)->nullable();
            $table->string('only_yung', 100)->nullable();
            $table->string('og', 100)->nullable();
            $table->string('third_party', 100)->nullable();
            $table->string('site_publication', 100)->nullable();
            $table->string('inf_mo', 100)->nullable();
            $table->string('code_ucjung', 100)->nullable();
            $table->string('code_ul', 100)->nullable();
            $table->text('audience')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matrix_ot');
    }
};