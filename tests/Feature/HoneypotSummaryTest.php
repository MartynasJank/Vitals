<?php

namespace Tests\Feature;

use App\Livewire\Honeypot;
use App\Services\HoneypotSummaryService;
use App\Services\ThreatIntelService;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class HoneypotSummaryTest extends TestCase
{
    public function test_polling_reuses_rankings_but_recent_and_interesting_sessions_stay_live(): void
    {
        Cache::flush();
        $this->freezeTime();
        $threat = Mockery::mock(ThreatIntelService::class);
        $threat->shouldReceive('getCowrieStats')->with(null)->twice()->andReturn(['total_sessions' => 12], ['total_sessions' => 15]);
        foreach (['getTopCredentials', 'getTopCowrieCommands', 'getTopCowrieDownloads', 'getTopUsernames', 'getTopPasswords'] as $method) {
            $threat->shouldReceive($method)->twice()->andReturn([]);
        }
        $threat->shouldReceive('getRecentCowrieSessions')->times(3)->andReturn([['session' => 'first']], [['session' => 'second']], [['session' => 'third']]);
        $threat->shouldReceive('getInterestingSessions')->times(3)->andReturn([]);
        $this->app->instance(ThreatIntelService::class, $threat);
        $component = new Honeypot;
        $component->loadData();
        $component->loadData();
        $this->assertSame(12, $component->stats['total_sessions']);
        $this->assertSame('second', $component->recentSessions[0]['session']);
        $this->travel(301)->seconds();
        $component->loadData();
        $this->assertSame(15, $component->stats['total_sessions']);
        $this->assertSame('third', $component->recentSessions[0]['session']);
    }

    public function test_countries_and_ignored_ip_changes_have_separate_caches(): void
    {
        Cache::flush();
        $threat = Mockery::mock(ThreatIntelService::class);
        $threat->shouldReceive('getCowrieStats')->with('DE')->twice()->andReturn(['total_sessions' => 10], ['total_sessions' => 3]);
        $threat->shouldReceive('getCowrieStats')->with('US')->once()->andReturn(['total_sessions' => 5]);
        foreach (['getTopCredentials', 'getTopCowrieCommands', 'getTopCowrieDownloads', 'getTopUsernames', 'getTopPasswords'] as $method) {
            $threat->shouldReceive($method)->times(3)->andReturn([]);
        }
        $service = new HoneypotSummaryService($threat);
        $this->assertSame(10, $service->get('DE')['stats']['total_sessions']);
        $this->assertSame(5, $service->get('US')['stats']['total_sessions']);
        $this->assertSame(10, $service->get('de')['stats']['total_sessions']);
        config(['security.ignored_ips' => ['192.0.2.1']]);
        $this->assertSame(3, $service->get('DE')['stats']['total_sessions']);
    }
}
