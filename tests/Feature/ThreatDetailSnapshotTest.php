<?php

namespace Tests\Feature;

use App\Livewire\IpDetail;
use App\Livewire\VhostDetail;
use App\Models\MalwareFile;
use App\Models\ThreatDetailSnapshot;
use App\Models\ThreatIp;
use App\Services\ThreatDetailSnapshotService;
use App\Services\ThreatIntelService;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ThreatDetailSnapshotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_05_05_000001_create_threat_ips_table.php', '2026_05_11_000001_create_malware_files_table.php', '2026_05_11_123145_create_malware_strings_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        (require glob(database_path('migrations/*_create_threat_detail_snapshots_table.php'))[0])->up();
        Cache::flush();
        $this->freezeTime();
        $this->withoutVite();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
    }

    public function test_cold_details_never_aggregate_and_reload_when_the_summary_is_ready(): void
    {
        $this->app->instance(ThreatIntelService::class, Mockery::mock(ThreatIntelService::class));
        ThreatIp::create(['ip' => '192.0.2.1']);
        $ip = Livewire::test(IpDetail::class, ['ip' => '192.0.2.1'])->assertSee('Preparing this detail summary');
        $host = Livewire::test(VhostDetail::class, ['vhost' => 'example.test'])->assertSee('Preparing this detail summary');
        $ip->call('checkSummary')->assertNoRedirect();
        $service = app(ThreatDetailSnapshotService::class);
        $service->request('ip', '192.0.2.1')->update(['payload' => $this->ipData(), 'refreshed_at' => now()]);
        $service->request('vhost', 'example.test')->update(['payload' => [], 'refreshed_at' => now()]);
        $ip->call('checkSummary')->assertRedirect(route('ip-detail', ['ip' => '192.0.2.1']));
        $host->call('checkSummary')->assertRedirect(route('threat-intel.vhost', ['vhost' => 'example.test']));
        $this->assertSame(2, ThreatDetailSnapshot::count());
    }

    public function test_unknown_ip_does_not_queue_an_expensive_summary(): void
    {
        Livewire::test(IpDetail::class, ['ip' => '192.0.2.99'])->assertSee('IP not found');
        $this->assertSame(0, ThreatDetailSnapshot::count());
    }

    public function test_prepared_ip_uses_serializable_file_ids_and_restores_models_in_order(): void
    {
        $profile = ThreatIp::create(['ip' => '192.0.2.1']);
        $files = [];
        foreach (['a', 'b'] as $character) {
            $files[] = MalwareFile::create(['sha256' => str_repeat($character, 64), 'file_path' => '/test', 'file_size_bytes' => 1, 'first_seen_at' => now(), 'last_seen_at' => now()]);
        }
        $data = $this->ipData() + ['profile' => $profile];
        $data['malware_files'] = [$files[1], $files[0]];
        $threat = Mockery::mock(ThreatIntelService::class);
        $threat->shouldReceive('getIpProfile')->with('192.0.2.1')->once()->andReturn($data);
        $this->app->instance(ThreatIntelService::class, $threat);
        $service = app(ThreatDetailSnapshotService::class);
        $snapshot = $service->request('ip', '192.0.2.1');
        $service->refresh($snapshot);
        $snapshot->refresh();
        $this->assertSame([$files[1]->id, $files[0]->id], $snapshot->payload['malware_files']);
        $this->assertArrayNotHasKey('profile', $snapshot->payload);
        $restored = $service->data($snapshot);
        $this->assertInstanceOf(MalwareFile::class, $restored['malware_files'][0]);
        $this->assertSame($files[1]->id, $restored['malware_files'][0]->id);
        $component = new IpDetail;
        $component->mount('192.0.2.1');
        $this->assertFalse($component->preparing);
        $this->assertSame(12, $component->nginxCount);
    }

    public function test_host_refresh_preserves_totals_and_filter_configuration_isolation(): void
    {
        $service = app(ThreatDetailSnapshotService::class);
        $snapshot = $service->request('vhost', 'example.test');
        $threat = Mockery::mock(ThreatIntelService::class);
        $threat->shouldReceive('getVhostProfile')->with('example.test')->once()->andReturn(['total_hits' => 42]);
        $this->app->instance(ThreatIntelService::class, $threat);
        $service->refresh($snapshot);
        $this->assertSame(42, $service->data($snapshot->fresh())['total_hits']);
        $this->assertNotSame($snapshot->id, $service->request('vhost', 'other.test')->id);
        config(['security.ignored_ips' => ['192.0.2.2']]);
        $this->assertNull($service->request('vhost', 'example.test')->payload);
        $this->assertNotSame($snapshot->id, $service->request('vhost', 'example.test')->id);
    }

    public function test_command_shares_the_main_summary_lock_and_preserves_results_after_failure(): void
    {
        $service = Mockery::mock(ThreatDetailSnapshotService::class)->makePartial();
        $this->app->instance(ThreatDetailSnapshotService::class, $service);
        $snapshot = $service->request('vhost', 'example.test');
        $snapshot->update(['payload' => ['total_hits' => 42], 'refreshed_at' => now()->subHour()]);
        $unused = $service->request('vhost', 'old.test');
        $unused->update(['requested_at' => now()->subDays(8)]);
        $lock = Cache::lock('threat-intel-refresh', 3600);
        $this->assertTrue($lock->get());
        $this->artisan('vitals:refresh-threat-details')->assertSuccessful();
        $this->assertNull($snapshot->fresh()->attempted_at);
        $lock->release();
        $service->shouldReceive('refresh')->once()->andThrow(new RuntimeException('Temporary database failure'));
        $this->artisan('vitals:refresh-threat-details')->assertExitCode(1);
        $this->assertSame(42, $snapshot->fresh()->payload['total_hits']);
        $this->assertNotNull($snapshot->fresh()->attempted_at);
        $this->assertNull($unused->fresh());
        $this->artisan('vitals:refresh-threat-details')->assertSuccessful();
    }

    private function ipData(): array
    {
        return ['ssh_count' => 0, 'nginx_count' => 12, 'cowrie_count' => 0, 'malware_count' => 0, 'malware_files' => [], 'ssh_attempts' => [], 'nginx_hits' => [], 'cowrie_sessions' => [], 'top_ssh_usernames' => [], 'nginx_scan_types' => [], 'top_nginx_paths' => [], 'activity_by_hour' => array_fill(0, 24, 0), 'vhost_breakdown' => []];
    }
}
