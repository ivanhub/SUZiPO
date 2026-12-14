<?php
// database/migrations/xxxx_add_is_blocked_to_requests_audiences_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests_audiences', function (Blueprint $table) {
            $table->boolean('is_blocked')->default(false)->after('seats');
        });
    }

    public function down(): void
    {
        Schema::table('requests_audiences', function (Blueprint $table) {
            $table->dropColumn('is_blocked');
        });
    }
};