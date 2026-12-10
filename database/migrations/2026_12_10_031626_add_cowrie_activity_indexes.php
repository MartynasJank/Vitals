<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cowrie_sessions', function (Blueprint $table) {
            $table->index('started_at');
            $table->index(['is_interesting', 'started_at']);
        });

        foreach (['cowrie_logins', 'cowrie_commands', 'cowrie_downloads'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->index('timestamp');
            });
        }
    }

    public function down(): void
    {
        Schema::table('cowrie_sessions', function (Blueprint $table) {
            $table->dropIndex(['started_at']);
            $table->dropIndex(['is_interesting', 'started_at']);
        });

        foreach (['cowrie_logins', 'cowrie_commands', 'cowrie_downloads'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropIndex(['timestamp']);
            });
        }
    }
};
