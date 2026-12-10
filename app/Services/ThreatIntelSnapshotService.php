<?php

namespace App\Services;

use App\Models\ThreatIntelSnapshot;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class ThreatIntelSnapshotService
{
    public function request(string $range = '24h', ?string $country = null): ThreatIntelSnapshot
    {
        $country = strtoupper($country ?? '');
        if (! in_array($range, ['24h', '7d', '30d'], true) || ($country !== '' && ! preg_match('/^[A-Z]{2}$/D', $country))) {
            throw new InvalidArgumentException('Invalid threat intelligence filter.');
        }

        $snapshot = ThreatIntelSnapshot::firstOrCreate(
            ['id' => $this->key($range, $country)],
            ['range' => $range, 'country_code' => $country, 'requested_at' => now()],
        );

        if ($snapshot->requested_at->lt(now()->subMinute())) {
            $snapshot->update(['requested_at' => now()]);
        }

        return $snapshot;
    }

    public function refresh(ThreatIntelSnapshot $snapshot): void
    {
        $service = app(ThreatIntelService::class);
        $country = $snapshot->country_code ?: null;
        $common = Cache::remember('threat-intel-common:'.$this->key('all', $country ?? ''), 300, fn (): array => [
            'availableCountries' => $service->getDistinctCountries(),
            'topCountries' => $service->getTopSourceCountries(),
            'topIsps' => $service->getTopIsps(countryCode: $country),
            'topOrgs' => $service->getTopOrgs(countryCode: $country),
            'topReferers' => $service->getTopReferers(countryCode: $country),
            'topUsernames' => $service->getTopSshUsernames(countryCode: $country),
            'topPaths' => $service->getTopNginxPaths(countryCode: $country),
            'repeatOffenderRate' => $service->getRepeatOffenderRate($country),
            'crossSourceIps' => $service->getCrossSourceIps($country),
            'attackOrigins' => $service->getAttackOrigins(),
            'anonymiserBreakdown' => $service->getAnonymiserBreakdown($country),
            'topAsns' => $service->getTopAsns(countryCode: $country),
        ]);

        $payload = $common + [
            'attackVolume' => $service->getAttackVolumeOverTime($snapshot->range, $country),
            'attackHeatmap' => $service->getAttackHeatmap($snapshot->range, $country),
            'topVhosts' => $service->getTopTargetedVhosts($snapshot->range, $country),
        ];

        $snapshot->update(['payload' => $payload, 'refreshed_at' => now()]);
    }

    public function key(string $range, string $country): string
    {
        $ignoredIps = config('security.ignored_ips', []);
        sort($ignoredIps);

        return hash('sha256', json_encode(['v1', $range, $country, config('app.timezone'), $ignoredIps]));
    }
}
