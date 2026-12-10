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
            $table->index(['referer', 'ip_id'], 'nginx_hits_referer_ip_covering_index')->lock('none');
            $table->index(['ip_id', 'scan_type'], 'nginx_hits_ip_scan_covering_index')->lock('none');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nginx_hits', function (Blueprint $table) {
            $table->dropIndex('nginx_hits_referer_ip_covering_index');
            $table->dropIndex('nginx_hits_ip_scan_covering_index');
        });
    }
};
