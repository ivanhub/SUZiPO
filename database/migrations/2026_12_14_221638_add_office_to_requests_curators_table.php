<?php
// database/migrations/xxxx_add_office_to_requests_curators_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests_curators', function (Blueprint $table) {
            $table->string('office', 50)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('requests_curators', function (Blueprint $table) {
            $table->dropColumn('office');
        });
    }
};