<?php

namespace Tests\Feature;

use App\Livewire\ThreatIntel;
use App\Models\ThreatIntelSnapshot;
use App\Services\ThreatIntelService;
use App\Services\ThreatIntelSnapshotService;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ThreatIntelSnapshotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require glob(database_path('migrations/*_create_threat_intel_snapshots_table.php'))[0])->up();
        Cache::flush();
        $this->freezeTime();
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
    }

    public function test_cold_page_and_polling_never_run_threat_aggregations(): void
    {
        $this->app->instance(ThreatIntelService::class, Mockery::mock(ThreatIntelService::class));
        $component = new ThreatIntel;
        $component->mount();
        $component->loadData();
        $this->assertSame([], $component->attackVolume);
        $this->assertNull($component->refreshedAt);
        $this->assertSame(1, ThreatIntelSnapshot::count());
        $html = Livewire::test(ThreatIntel::class)->html();
        $this->assertStringContainsString('Preparing this summary', $html);
        foreach (['volumeChart', 'heatmapChart', 'countriesChart', 'ispsChart', 'orgsChart', 'asnsChart', 'originsMap'] as $id) {
            $this->assertStringContainsString('id="'.$id.'"', $html);
        }
    }

    public function test_filters_read_separate_summaries_and_never_show_the_previous_filter_results(): void
    {
        $service = app(ThreatIntelSnapshotService::class);
        $snapshot = $service->request();
        $snapshot->update(['payload' => [
            'topPaths' => [['path' => '/.env', 'scan_type' => 'env_probe', 'count' => 12]],
            'availableCountries' => [['country_code' => 'DE', 'country' => 'Germany']],
        ], 'refreshed_at' => now()]);
        $component = new ThreatIntel;
        $component->mount();
        $this->assertSame('/.env', $component->topPaths[0]['path']);
        $this->assertNotNull($component->refreshedAt);
        $component->countryFilter = 'DE';
        $component->updatedCountryFilter();
        $this->assertSame([], $component->topPaths);
        $this->assertNull($component->refreshedAt);
        $this->assertCount(1, $component->availableCountries);
        $component->setRange('7d');
        $this->assertSame(3, ThreatIntelSnapshot::count());
        $this->assertNotSame($service->request('7d', 'DE')->id, $service->request('24h', 'DE')->id);
        $this->assertSame($service->request('7d', 'DE')->id, $service->request('7d', 'de')->id);
    }

    public function test_security_and_timezone_changes_do_not_reuse_old_summaries(): void
    {
        $service = app(ThreatIntelSnapshotService::class);
        $original = $service->request()->id;
        config(['security.ignored_ips' => ['192.0.2.1']]);
        $ignored = $service->request()->id;
        $this->assertNotSame($original, $ignored);
        config(['app.timezone' => 'UTC']);
        $this->assertNotSame($ignored, $service->request()->id);
    }

    public function test_refresh_saves_complete_results_and_reuses_common_rankings_across_ranges(): void
    {
        $threat = $this->mockThreatService();
        $threat->shouldReceive('getAttackVolumeOverTime')->with('24h', 'DE')->once()->andReturn([['label' => 'test', 'ssh' => 2, 'nginx' => 3]]);
        $threat->shouldReceive('getAttackVolumeOverTime')->with('7d', 'DE')->once()->andReturn([]);
        $threat->shouldReceive('getAttackHeatmap')->twice()->andReturn(array_fill(0, 24, 0));
        $threat->shouldReceive('getTopTargetedVhosts')->twice()->andReturn([]);
        $service = app(ThreatIntelSnapshotService::class);
        $day = $service->request('24h', 'DE');
        $week = $service->request('7d', 'DE');
        $service->refresh($day);
        $service->refresh($week);
        $this->assertSame(3, $day->fresh()->payload['attackVolume'][0]['nginx']);
        $this->assertCount(24, $week->fresh()->payload['attackHeatmap']);
        $this->assertNotNull($week->fresh()->refreshed_at);
    }

    public function test_failed_refresh_keeps_the_last_successful_payload_and_timestamp(): void
    {
        $threat = $this->mockThreatService();
        $threat->shouldReceive('getAttackVolumeOverTime')->once()->andThrow(new RuntimeException('Database unavailable'));
        $service = app(ThreatIntelSnapshotService::class);
        $snapshot = $service->request();
        $snapshot->update(['payload' => ['topPaths' => [['path' => '/previous']]], 'refreshed_at' => now()->subHour()]);
        $previousTime = $snapshot->refreshed_at->toIso8601String();
        try {
            $service->refresh($snapshot);
            $this->fail('Refresh must fail.');
        } catch (RuntimeException) {
            $this->assertSame('/previous', $snapshot->fresh()->payload['topPaths'][0]['path']);
            $this->assertSame($previousTime, $snapshot->fresh()->refreshed_at->toIso8601String());
        }
    }

    public function test_command_skips_concurrent_runs_and_prunes_only_unused_summaries(): void
    {
        $service = Mockery::mock(ThreatIntelSnapshotService::class)->makePartial();
        $service->shouldReceive('refresh')->once();
        $this->app->instance(ThreatIntelSnapshotService::class, $service);
        $active = $service->request();
        $unused = $service->request('7d', 'DE');
        $unused->update(['requested_at' => now()->subDays(8)]);
        $lock = Cache::lock('threat-intel-refresh', 3600);
        $this->assertTrue($lock->get());
        $this->artisan('vitals:refresh-threat-intel')->assertSuccessful();
        $this->assertTrue($unused->fresh() !== null);
        $lock->release();
        $this->artisan('vitals:refresh-threat-intel')->assertSuccessful();
        $this->assertNull($unused->fresh());
        $this->assertNotNull($active->fresh()->attempted_at);
        $this->artisan('vitals:refresh-threat-intel')->assertSuccessful();
    }

    private function mockThreatService(): Mockery\MockInterface
    {
        $threat = Mockery::mock(ThreatIntelService::class);
        foreach (['getDistinctCountries', 'getTopSourceCountries', 'getTopIsps', 'getTopOrgs', 'getTopReferers', 'getTopSshUsernames', 'getTopNginxPaths', 'getCrossSourceIps', 'getAttackOrigins', 'getTopAsns'] as $method) {
            $threat->shouldReceive($method)->once()->andReturn([]);
        }
        $threat->shouldReceive('getAnonymiserBreakdown')->once()->andReturn(['vpn' => 0, 'proxy' => 0, 'tor' => 0, 'clean' => 0, 'total' => 0]);
        $threat->shouldReceive('getRepeatOffenderRate')->once()->andReturn(0.0);
        $this->app->instance(ThreatIntelService::class, $threat);

        return $threat;
    }
}
