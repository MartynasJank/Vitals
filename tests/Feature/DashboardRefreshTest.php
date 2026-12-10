<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Models\ResourceSnapshot;
use App\Services\ServerService;
use App\Services\SystemServiceManager;
use App\Services\ThreatIntelService;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class DashboardRefreshTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            '2026_04_30_220249_create_resource_snapshots_table.php',
            '2026_04_30_220249_create_site_checks_table.php',
            '2026_05_05_000001_create_threat_ips_table.php',
            '2026_05_06_000001_create_cowrie_sessions_table.php',
            '2026_05_06_000003_create_cowrie_commands_table.php',
            '2026_05_06_000004_create_cowrie_downloads_table.php',
            '2026_05_15_170734_add_network_columns_to_resource_snapshots_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        Cache::flush();
    }

    public function test_polling_reuses_threat_counts_but_keeps_resource_measurements_live(): void
    {
        $this->freezeTime();
        $server = Mockery::mock(ServerService::class);
        foreach ([
            'getCpuPercent' => 12.0,
            'getRamStats' => ['used_mb' => 100, 'total_mb' => 1000],
            'getDiskStats' => ['used_gb' => 10.0, 'total_gb' => 100.0, 'percent' => 10.0],
            'getSwapStats' => ['used_mb' => 0, 'total_mb' => 1000],
            'getLoadAverage' => ['one' => 0.1, 'five' => 0.1, 'fifteen' => 0.1],
            'getCoreCount' => 4,
            'getServerUptime' => '1d',
            'getNetworkStats' => ['rx_rate_kbps' => 1.0, 'tx_rate_kbps' => 1.0],
            'getTcpStats' => ['total' => 1, 'established' => 1, 'time_wait' => 0],
        ] as $method => $value) {
            $server->shouldReceive($method)->times(3)->andReturn($value);
        }
        $this->app->instance(ServerService::class, $server);
        $manager = Mockery::mock(SystemServiceManager::class);
        $manager->shouldReceive('getSummary')->twice()->andReturn([]);
        $this->app->instance(SystemServiceManager::class, $manager);
        $threat = Mockery::mock(ThreatIntelService::class);
        $threat->shouldReceive('getTotalAttacksLast24h')->twice()->andReturn(100, 110);
        $threat->shouldReceive('getTotalAttacksLastHour')->twice()->andReturn(10, 11);
        $this->app->instance(ThreatIntelService::class, $threat);

        $dashboard = new Dashboard;
        $dashboard->refresh();
        $dashboard->refresh();
        $this->assertSame(100, $dashboard->attacksLast24h);
        $this->assertSame(10, $dashboard->attacksLastHour);
        $this->travel(61)->seconds();
        $dashboard->refresh();
        $this->assertSame(110, $dashboard->attacksLast24h);
        $this->assertSame(11, $dashboard->attacksLastHour);
    }

    public function test_history_uses_the_latest_sixty_snapshots_and_caches_attack_volume(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 65; $i++) {
            ResourceSnapshot::create([
                'cpu_percent' => $i, 'ram_used_mb' => 100, 'ram_total_mb' => 1000,
                'disk_used_gb' => 10, 'disk_total_gb' => 100,
                'recorded_at' => now()->subMinutes(65 - $i),
            ]);
        }
        $threat = Mockery::mock(ThreatIntelService::class);
        $threat->shouldReceive('getAttackVolumeOverTime')->with('24h')->once()->andReturn([]);
        $this->app->instance(ThreatIntelService::class, $threat);

        $dashboard = new Dashboard;
        $data = $dashboard->render()->getData();
        $dashboard->render();

        $this->assertCount(60, $data['cpuHistory']);
        $this->assertEquals(5, $data['cpuHistory']->first());
        $this->assertEquals(64, $data['cpuHistory']->last());
    }
}
