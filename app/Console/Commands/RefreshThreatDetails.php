<?php

namespace App\Console\Commands;

use App\Models\ThreatDetailSnapshot;
use App\Services\ThreatDetailSnapshotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RefreshThreatDetails extends Command
{
    protected $signature = 'vitals:refresh-threat-details {--limit=1 : Maximum summaries to refresh}';

    protected $description = 'Prepare IP and host detail summaries outside web requests';

    public function handle(ThreatDetailSnapshotService $service): int
    {
        $lock = Cache::lock('threat-intel-refresh', 3600);
        if (! $lock->get()) {
            return self::SUCCESS;
        }

        try {
            ThreatDetailSnapshot::where('requested_at', '<', now()->subDays(7))->delete();
            $snapshots = ThreatDetailSnapshot::where('requested_at', '>=', now()->subDay())
                ->where(fn ($query) => $query->whereNull('refreshed_at')->orWhere('refreshed_at', '<', now()->subMinutes(5)))
                ->where(fn ($query) => $query->whereNull('attempted_at')->orWhere('attempted_at', '<', now()->subMinutes(5)))
                ->orderBy('refreshed_at')
                ->orderByDesc('requested_at')
                ->limit(max(1, min(3, (int) $this->option('limit'))))
                ->get();

            $failed = false;
            foreach ($snapshots as $snapshot) {
                if ($snapshot->id !== $service->key($snapshot->type, $snapshot->subject)) {
                    $snapshot->delete();

                    continue;
                }
                $snapshot->update(['attempted_at' => now()]);
                try {
                    $service->refresh($snapshot);
                    $this->info("Prepared {$snapshot->type} detail summary");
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
