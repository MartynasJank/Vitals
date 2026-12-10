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
            $table->index(['ip_id', 'timestamp'], 'nginx_hits_ip_timestamp_index')->lock('none');
            $table->index(['vhost', 'ip_id', 'timestamp', 'scan_type'], 'nginx_hits_vhost_activity_index')->lock('none');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nginx_hits', function (Blueprint $table) {
            $table->dropIndex('nginx_hits_ip_timestamp_index');
            $table->dropIndex('nginx_hits_vhost_activity_index');
        });
    }
};
