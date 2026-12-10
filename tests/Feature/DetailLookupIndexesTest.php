<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DetailLookupIndexesTest extends TestCase
{
    public function test_detail_indexes_preserve_latest_hits_and_host_totals(): void
    {
        foreach (['2026_05_05_000001_create_threat_ips_table.php', '2026_05_05_000003_create_threat_nginx_hits_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::table('nginx_hits', fn (Blueprint $table) => $table->string('vhost')->nullable());
        $ip = DB::table('threat_ips')->insertGetId(['ip' => '192.0.2.1']);
        $other = DB::table('threat_ips')->insertGetId(['ip' => '192.0.2.2']);
        DB::table('nginx_hits')->insert([
            ['ip_id' => $ip, 'vhost' => 'example.test', 'timestamp' => '2026-12-09 10:00:00', 'scan_type' => 'other'],
            ['ip_id' => $ip, 'vhost' => 'example.test', 'timestamp' => '2026-12-09 11:00:00', 'scan_type' => 'env_probe'],
            ['ip_id' => $other, 'vhost' => 'example.test', 'timestamp' => '2026-12-09 12:00:00', 'scan_type' => 'other'],
            ['ip_id' => $ip, 'vhost' => 'other.test', 'timestamp' => '2026-12-09 13:00:00', 'scan_type' => 'other'],
        ]);
        $latest = 'SELECT * FROM nginx_hits WHERE ip_id = ? ORDER BY timestamp DESC LIMIT 2';
        $hosts = 'SELECT COUNT(*) AS hits, COUNT(DISTINCT ip_id) AS ips, MIN(timestamp) AS first_hit, MAX(timestamp) AS last_hit FROM nginx_hits WHERE vhost = ? AND ip_id NOT IN (?)';
        $beforeLatest = DB::select($latest, [$ip]);
        $beforeHosts = DB::select($hosts, ['example.test', $other]);
        $migration = require glob(database_path('migrations/*_add_detail_lookup_indexes_to_nginx_hits_table.php'))[0];
        $migration->up();
        $this->assertEquals($beforeLatest, DB::select($latest, [$ip]));
        $this->assertEquals($beforeHosts, DB::select($hosts, ['example.test', $other]));
        $this->assertSame(2, (int) $beforeHosts[0]->hits);
        $this->assertStringContainsString('nginx_hits_ip_timestamp_index', json_encode(DB::select('EXPLAIN QUERY PLAN '.$latest, [$ip])));
        $this->assertStringNotContainsString('TEMP B-TREE', json_encode(DB::select('EXPLAIN QUERY PLAN '.$latest, [$ip])));
        $this->assertStringContainsString('COVERING INDEX nginx_hits_vhost_activity_index', json_encode(DB::select('EXPLAIN QUERY PLAN '.$hosts, ['example.test', $other])));
        $migration->down();
        $this->assertEquals($beforeLatest, DB::select($latest, [$ip]));
        $this->assertEquals($beforeHosts, DB::select($hosts, ['example.test', $other]));
    }
}
