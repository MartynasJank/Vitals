<?php

namespace Tests\Feature;

use App\Models\SiteCheck;
use App\Services\SiteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SiteHistoryPerformanceTest extends TestCase
{
    public function test_recent_statuses_are_limited_per_site_while_totals_keep_full_history(): void
    {
        $this->freezeTime();
        (require database_path('migrations/2026_04_30_220249_create_site_checks_table.php'))->up();
        $migration = require glob(database_path('migrations/*_add_url_checked_at_index_to_site_checks_table.php'))[0];
        $migration->up();
        foreach (['https://one.test', 'https://two.test'] as $url) {
            for ($i = 0; $i < 30; $i++) {
                SiteCheck::create(['site_name' => $url, 'url' => $url, 'status' => $i % 3 === 0 ? 'down' : 'up', 'response_ms' => 100 + $i, 'checked_at' => now()->subMinutes(30 - $i)]);
            }
            SiteCheck::create(['site_name' => $url, 'url' => $url, 'status' => 'down', 'checked_at' => now()->subDays(2)]);
        }
        $queries = [];
        DB::listen(function ($event) use (&$queries) {
            $queries[] = $event->sql;
        });
        $stats = app(SiteService::class)->getSiteStats(['https://one.test', 'https://two.test', 'https://empty.test']);
        $expected = array_map(fn ($i) => $i % 3 === 0 ? 'down' : 'up', range(10, 29));
        foreach (['https://one.test', 'https://two.test'] as $url) {
            $this->assertSame($expected, $stats[$url]['recent_statuses']);
            $this->assertSame(31, $stats[$url]['check_count']);
            $this->assertSame(66.7, $stats[$url]['uptime_24h']);
            $this->assertSame(128, $stats[$url]['p95_ms']);
        }
        $this->assertSame([], $stats['https://empty.test']['recent_statuses']);
        $statusQueries = array_values(array_filter($queries, fn ($sql) => str_starts_with($sql, 'select "status"')));
        $this->assertCount(3, $statusQueries);
        foreach ($statusQueries as $sql) {
            $this->assertStringContainsString('limit 20', $sql);
        }
        $plan = json_encode(DB::select('EXPLAIN QUERY PLAN SELECT status FROM site_checks WHERE url = ? ORDER BY checked_at DESC LIMIT 20', ['https://one.test']));
        $this->assertStringContainsString('site_checks_url_checked_at_index', $plan);
        $this->assertStringNotContainsString('TEMP B-TREE', $plan);
        $migration->down();
        $this->assertFalse(Schema::hasIndex('site_checks', 'site_checks_url_checked_at_index'));
        $this->assertSame($expected, app(SiteService::class)->getSiteStats(['https://one.test'])['https://one.test']['recent_statuses']);
    }
}
