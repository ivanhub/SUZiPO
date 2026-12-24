<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Добавляем колонку только если её ещё нет
        if (!Schema::hasColumn('requests', 'matrix_num')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->integer('matrix_num')->nullable()->after('course_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('requests', 'matrix_num')) {
            Schema::table('requests', function (Blueprint $table) {
                $table->dropColumn('matrix_num');
            });
        }
    }
};