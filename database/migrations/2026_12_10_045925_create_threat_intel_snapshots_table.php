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
        Schema::create('threat_intel_snapshots', function (Blueprint $table) {
            $table->string('id', 64)->primary();
            $table->string('range', 3);
            $table->string('country_code', 2);
            $table->json('payload')->nullable();
            $table->timestamp('requested_at')->index();
            $table->timestamp('refreshed_at')->nullable();
            $table->timestamp('attempted_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('threat_intel_snapshots');
    }
};
