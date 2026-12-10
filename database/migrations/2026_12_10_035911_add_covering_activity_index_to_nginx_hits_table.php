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
        Schema::table('nginx_hits', function (Blueprint $table) {
            $table->index(['timestamp', 'ip_id', 'scan_type'], 'nginx_hits_activity_covering_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nginx_hits', function (Blueprint $table) {
            $table->dropIndex('nginx_hits_activity_covering_index');
        });
    }
};
