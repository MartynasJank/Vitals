<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NginxActivityIndexTest extends TestCase
{
    public function test_recent_attack_count_can_use_a_covering_index_without_changing_results(): void
    {
        foreach ([
            '2026_05_05_000001_create_threat_ips_table.php',
            '2026_05_05_000003_create_threat_nginx_hits_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        $source = DB::table('threat_ips')->insertGetId(['ip' => '192.0.2.1']);
        $ignored = DB::table('threat_ips')->insertGetId(['ip' => '192.0.2.2']);
        DB::table('nginx_hits')->insert([
            ['ip_id' => $source, 'timestamp' => '2026-12-09 00:00:00', 'scan_type' => 'other'],
            ['ip_id' => $source, 'timestamp' => '2026-12-08 23:59:59', 'scan_type' => 'other'],
            ['ip_id' => $ignored, 'timestamp' => '2026-12-09 12:00:00', 'scan_type' => 'env_probe'],
        ]);
        $migration = require glob(database_path('migrations/*_add_covering_activity_index_to_nginx_hits_table.php'))[0];
        $sql = 'SELECT COUNT(*) AS count FROM nginx_hits WHERE timestamp >= ? AND scan_type IS NOT NULL AND ip_id NOT IN (?)';
        $bindings = ['2026-12-09 00:00:00', $ignored];
        $before = DB::selectOne($sql, $bindings)->count;

        $migration->up();

        $this->assertSame(1, (int) $before);
        $this->assertSame((int) $before, (int) DB::selectOne($sql, $bindings)->count);
        $plan = json_encode(DB::select('EXPLAIN QUERY PLAN '.$sql, $bindings));
        $this->assertStringContainsString('COVERING INDEX nginx_hits_activity_covering_index', $plan);
        $this->assertTrue(Schema::hasIndex('nginx_hits', ['timestamp', 'ip_id', 'scan_type']));

        $migration->down();

        $this->assertFalse(Schema::hasIndex('nginx_hits', 'nginx_hits_activity_covering_index'));
        $this->assertTrue(Schema::hasIndex('nginx_hits', ['timestamp']));
        $this->assertTrue(Schema::hasIndex('nginx_hits', ['scan_type']));
        $this->assertSame(1, (int) DB::selectOne($sql, $bindings)->count);
    }
}
