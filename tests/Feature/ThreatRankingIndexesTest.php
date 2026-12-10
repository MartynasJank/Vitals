<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ThreatRankingIndexesTest extends TestCase
{
    public function test_rankings_use_covering_indexes_without_changing_results(): void
    {
        foreach ([
            '2026_05_05_000001_create_threat_ips_table.php',
            '2026_05_05_000003_create_threat_nginx_hits_table.php',
            '2026_05_05_200234_add_geo_and_org_to_threat_tables.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }
        Schema::table('nginx_hits', fn (Blueprint $table) => $table->index('ip_id', 'nginx_hits_ip_id_foreign'));
        $source = DB::table('threat_ips')->insertGetId(['ip' => '192.0.2.1']);
        $ignored = DB::table('threat_ips')->insertGetId(['ip' => '192.0.2.2']);
        $longReferer = 'https://example.test/'.str_repeat('a', 450);
        DB::table('nginx_hits')->insert([
            ['ip_id' => $source, 'referer' => $longReferer.'1', 'scan_type' => 'env_probe'],
            ['ip_id' => $source, 'referer' => $longReferer.'1', 'scan_type' => 'other'],
            ['ip_id' => $source, 'referer' => $longReferer.'2', 'scan_type' => 'other'],
            ['ip_id' => $source, 'referer' => null, 'scan_type' => 'other'],
            ['ip_id' => $ignored, 'referer' => 'https://ignored.test', 'scan_type' => 'other'],
        ]);
        $queries = [
            'nginx_hits_referer_ip_covering_index' => 'SELECT referer, COUNT(*) AS count FROM nginx_hits WHERE referer IS NOT NULL AND ip_id NOT IN (?) GROUP BY referer ORDER BY count DESC LIMIT 15',
            'nginx_hits_ip_scan_covering_index' => 'SELECT DISTINCT ip_id FROM nginx_hits WHERE scan_type IS NOT NULL AND ip_id NOT IN (?)',
        ];
        $before = [];
        foreach ($queries as $index => $sql) {
            $before[$index] = DB::select($sql, [$ignored]);
        }
        $this->assertCount(2, $before['nginx_hits_referer_ip_covering_index']);
        $this->assertSame(2, (int) $before['nginx_hits_referer_ip_covering_index'][0]->count);
        $this->assertSame([$source], array_column($before['nginx_hits_ip_scan_covering_index'], 'ip_id'));
        $migration = require glob(database_path('migrations/*_add_threat_ranking_indexes_to_nginx_hits_table.php'))[0];
        $migration->up();

        foreach ($queries as $index => $sql) {
            $this->assertEquals($before[$index], DB::select($sql, [$ignored]));
            $this->assertStringContainsString('COVERING INDEX '.$index, json_encode(DB::select('EXPLAIN QUERY PLAN '.$sql, [$ignored])));
        }

        $migration->down();

        foreach ($queries as $index => $sql) {
            $this->assertFalse(Schema::hasIndex('nginx_hits', $index));
            $this->assertEquals($before[$index], DB::select($sql, [$ignored]));
        }
        $this->assertTrue(Schema::hasIndex('nginx_hits', ['ip_id']));
        $this->assertTrue(Schema::hasIndex('nginx_hits', ['scan_type']));
    }
}
