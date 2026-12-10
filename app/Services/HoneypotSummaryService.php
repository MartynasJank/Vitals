<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class HoneypotSummaryService
{
    public function __construct(private readonly ThreatIntelService $threat) {}

    public function get(?string $country = null): array
    {
        $country = $country ? strtoupper($country) : null;
        $ignored = config('security.ignored_ips', []);
        sort($ignored);
        $key = 'honeypot-summary:v1:'.hash('sha256', json_encode([$country, $ignored]));

        return Cache::remember($key, 300, fn (): array => [
            'stats' => $this->threat->getCowrieStats($country),
            'topCredentials' => $this->threat->getTopCredentials(countryCode: $country),
            'topCommands' => $this->threat->getTopCowrieCommands(countryCode: $country),
            'topDownloads' => $this->threat->getTopCowrieDownloads(countryCode: $country),
            'topUsernames' => $this->threat->getTopUsernames(countryCode: $country),
            'topPasswords' => $this->threat->getTopPasswords(countryCode: $country),
        ]);
    }
}
