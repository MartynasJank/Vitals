<?php

namespace Tests\Feature;

use App\Livewire\Sites;
use App\Models\SiteCheck;
use App\Services\SiteService;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Mockery;
use Tests\TestCase;

class StoredSiteStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_04_30_220249_create_site_checks_table.php'))->up();
        Cache::flush();
        Http::preventStrayRequests();
        Process::preventStrayProcesses();
    }

    public function test_stored_status_uses_latest_check_and_does_not_probe_sites(): void
    {
        $service = Mockery::mock(SiteService::class)->makePartial();
        $service->shouldReceive('discoverSites')->once()->andReturn([
            ['name' => 'example.test', 'url' => 'https://example.test'],
            ['name' => 'new.test', 'url' => 'https://new.test'],
        ]);
        foreach (['down', 'up'] as $status) {
            SiteCheck::create([
                'site_name' => 'example.test', 'url' => 'https://example.test',
                'status' => $status, 'response_ms' => 123, 'status_code' => 200, 'checked_at' => now(),
            ]);
        }
        Cache::put('ssl_expiry_example.test', 42, 3600);
        Cache::put('site_details:'.sha1('https://example.test'), ['redirects_to_https' => true], 3600);

        $sites = $service->getStoredSites();

        $this->assertSame('up', $sites[0]['status']);
        $this->assertSame(123, $sites[0]['response_ms']);
        $this->assertSame(42, $sites[0]['ssl_days']);
        $this->assertTrue($sites[0]['redirects_to_https']);
        $this->assertSame('unknown', $sites[1]['status']);
        $this->assertNull($sites[1]['response_ms']);
        Http::assertNothingSent();
        Process::assertNothingRan();
    }

    public function test_mount_and_poll_only_load_stored_results_without_creating_checks(): void
    {
        $service = Mockery::mock(SiteService::class);
        $service->shouldReceive('getStoredSites')->twice()->andReturn([]);
        $service->shouldReceive('getSiteStats')->with([])->twice()->andReturn([]);
        $this->app->instance(SiteService::class, $service);

        $component = new Sites;
        $component->mount();
        $component->loadSites();

        $this->assertSame(0, SiteCheck::count());
        Http::assertNothingSent();
        Process::assertNothingRan();
    }

    public function test_manual_probe_caches_security_details_and_ssl_probe_has_a_timeout(): void
    {
        Http::fake([
            'https://example.test' => Http::response('', 200, ['strict-transport-security' => 'max-age=31536000']),
            'http://example.test/' => Http::response('', 301, ['Location' => 'https://example.test']),
        ]);
        Process::fake(['*' => Process::result(output: 'notAfter=Dec 31 23:59:59 2030 GMT')]);
        $service = new SiteService;

        $result = $service->checkSite('https://example.test');
        $this->assertSame('up', $result['status']);
        $details = Cache::get('site_details:'.sha1('https://example.test'));
        $this->assertTrue($details['security_headers']['hsts']);
        $this->assertTrue($details['redirects_to_https']);
        $this->assertNotNull($service->getSslExpiry('example.test'));
        Process::assertRan(fn ($process) => $process->timeout === 5);
    }

    public function test_ssl_timeout_returns_unknown_instead_of_failing_the_check(): void
    {
        $process = new \Symfony\Component\Process\Process(['openssl']);
        $process->setTimeout(5);
        $timeout = new ProcessTimedOutException(
            new \Symfony\Component\Process\Exception\ProcessTimedOutException($process, 1),
            Mockery::mock(ProcessResult::class)
        );
        Process::fake(fn () => throw $timeout);

        $this->assertNull((new SiteService)->getSslExpiry('example.test'));
    }
}
