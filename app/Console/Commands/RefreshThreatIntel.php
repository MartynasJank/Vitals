<?php

namespace App\Console\Commands;

use App\Models\ThreatIntelSnapshot;
use App\Services\ThreatIntelSnapshotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RefreshThreatIntel extends Command
{
    protected $signature = 'vitals:refresh-threat-intel {--limit=1 : Maximum summaries to refresh}';

    protected $description = 'Prepare threat intelligence summaries outside web requests';

    public function handle(ThreatIntelSnapshotService $service): int
    {
        $lock = Cache::lock('threat-intel-refresh', 3600);
        if (! $lock->get()) {
            return self::SUCCESS;
        }

        try {
            $service->request();
            ThreatIntelSnapshot::where('requested_at', '<', now()->subDays(7))->delete();
            $snapshots = ThreatIntelSnapshot::where('requested_at', '>=', now()->subDay())
                ->where(fn ($query) => $query->whereNull('refreshed_at')->orWhere('refreshed_at', '<', now()->subMinutes(5)))
                ->where(fn ($query) => $query->whereNull('attempted_at')->orWhere('attempted_at', '<', now()->subMinutes(5)))
                ->orderBy('refreshed_at')
                ->orderByDesc('requested_at')
                ->limit(max(1, min(3, (int) $this->option('limit'))))
                ->get();

            $failed = false;
            foreach ($snapshots as $snapshot) {
                if ($snapshot->id !== $service->key($snapshot->range, $snapshot->country_code)) {
                    $snapshot->delete();

                    continue;
                }
                $snapshot->update(['attempted_at' => now()]);
                try {
                    $service->refresh($snapshot);
                    $this->info("Prepared {$snapshot->range} ".($snapshot->country_code ?: 'all countries'));
                } catch (Throwable $exception) {
                    report($exception);
                    $this->error('Could not refresh a threat intelligence summary; previous results were preserved.');
                    $failed = true;
                }
            }

            return $failed ? self::FAILURE : self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
