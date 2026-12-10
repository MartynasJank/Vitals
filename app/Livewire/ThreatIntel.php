<?php

namespace App\Livewire;

use App\Services\ThreatIntelSnapshotService;
use Illuminate\View\View;
use Livewire\Attributes\Poll;
use Livewire\Component;

class ThreatIntel extends Component
{
    public string $timeRange = '24h';

    public string $countryFilter = '';

    /** @var array<int, array{country: string, country_code: string}> */
    public array $availableCountries = [];

    /** @var array<int, array{label: string, ssh: int, nginx: int}> */
    public array $attackVolume = [];

    /** @var array<int, array{country: string, country_code: string, count: int}> */
    public array $topCountries = [];

    /** @var array<int, array{isp: string, count: int}> */
    public array $topIsps = [];

    /** @var array<int, array{org: string, count: int}> */
    public array $topOrgs = [];

    /** @var array<int, array{referer: string, count: int}> */
    public array $topReferers = [];

    /** @var array<int, array{username: string, count: int}> */
    public array $topUsernames = [];

    /** @var array<int, array{path: string, count: int, scan_type: string}> */
    public array $topPaths = [];

    public float $repeatOffenderRate = 0.0;

    /** @var array<int, array{ip: string, country: string|null, country_code: string|null, isp: string|null, ssh_count: int, nginx_count: int, total_hits: int}> */
    public array $crossSourceIps = [];

    /** @var array<int, int> */
    public array $attackHeatmap = [];

    /** @var array<int, array{lat: float, lon: float, count: int}> */
    public array $attackOrigins = [];

    /** @var array{vpn: int, proxy: int, tor: int, clean: int, total: int} */
    public array $anonymiserBreakdown = ['vpn' => 0, 'proxy' => 0, 'tor' => 0, 'clean' => 0, 'total' => 0];

    /** @var array<int, array{asn: string, org: string|null, count: int}> */
    public array $topAsns = [];

    /** @var array<int, array{vhost: string, count: int}> */
    public array $topVhosts = [];

    public ?string $refreshedAt = null;

    public function mount(): void
    {
        $this->loadData();
    }

    #[Poll('10s')]
    public function loadData(): void
    {
        $snapshot = app(ThreatIntelSnapshotService::class)->request($this->timeRange, $this->countryFilter ?: null);
        $defaults = get_class_vars(self::class);
        foreach (['availableCountries', 'attackVolume', 'topCountries', 'topIsps', 'topOrgs',
            'topReferers', 'topUsernames', 'topPaths', 'repeatOffenderRate', 'crossSourceIps',
            'attackHeatmap', 'attackOrigins', 'anonymiserBreakdown', 'topAsns', 'topVhosts'] as $property) {
            $this->{$property} = $snapshot->payload[$property] ?? $defaults[$property];
        }
        if ($this->availableCountries === [] && $this->countryFilter !== '') {
            $this->availableCountries = app(ThreatIntelSnapshotService::class)->request()->payload['availableCountries'] ?? [];
        }
        $this->refreshedAt = $snapshot->refreshed_at?->toIso8601String();
    }

    public function setRange(string $range): void
    {
        abort_unless(in_array($range, ['24h', '7d', '30d'], true), 422);
        $this->timeRange = $range;
        $this->loadData();
    }

    public function updatedCountryFilter(): void
    {
        $this->loadData();
    }

    public function render(): View
    {
        return view('livewire.threat_intel');
    }
}
