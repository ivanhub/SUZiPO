<?php
// database/migrations/xxxx_add_audience_fields_to_requests_audiences_table.php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requests_audiences', function (Blueprint $table) {
            $table->text('note')->nullable()->after('seats');
            $table->string('computers', 100)->nullable()->after('note');
            $table->string('po1', 500)->nullable()->after('computers');
            $table->string('pc_po1', 100)->nullable()->after('po1');
            $table->string('po2', 500)->nullable()->after('pc_po1');
            $table->string('pc_po2', 100)->nullable()->after('po2');
            $table->text('access_to_is')->nullable()->after('pc_po2');
        });
    }

    public function down(): void
    {
        Schema::table('requests_audiences', function (Blueprint $table) {
            $table->dropColumn(['note', 'computers', 'po1', 'pc_po1', 'po2', 'pc_po2', 'access_to_is']);
        });
    }
};