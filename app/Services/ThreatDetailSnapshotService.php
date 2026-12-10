<?php

namespace App\Services;

use App\Models\MalwareFile;
use App\Models\ThreatDetailSnapshot;
use InvalidArgumentException;

class ThreatDetailSnapshotService
{
    public function request(string $type, string $subject): ThreatDetailSnapshot
    {
        if (! in_array($type, ['ip', 'vhost'], true) || $subject === '' || strlen($subject) > 255
            || ($type === 'ip' && ! filter_var($subject, FILTER_VALIDATE_IP))) {
            throw new InvalidArgumentException('Invalid detail summary subject.');
        }

        $snapshot = ThreatDetailSnapshot::firstOrCreate(
            ['id' => $this->key($type, $subject)],
            ['type' => $type, 'subject' => $subject, 'requested_at' => now()],
        );
        if ($snapshot->requested_at->lt(now()->subMinute())) {
            $snapshot->update(['requested_at' => now()]);
        }

        return $snapshot;
    }

    public function data(ThreatDetailSnapshot $snapshot): ?array
    {
        $data = $snapshot->payload;
        if ($data !== null && $snapshot->type === 'ip') {
            $ids = $data['malware_files'] ?? [];
            $files = MalwareFile::with('highlights')->whereIn('id', $ids)->get()->keyBy('id');
            $data['malware_files'] = collect($ids)->map(fn ($id) => $files->get($id))->filter()->values()->all();
        }

        return $data;
    }

    public function refresh(ThreatDetailSnapshot $snapshot): void
    {
        $service = app(ThreatIntelService::class);
        $data = match ($snapshot->type) {
            'ip' => $service->getIpProfile($snapshot->subject) ?? [],
            'vhost' => $service->getVhostProfile($snapshot->subject),
        };
        if ($snapshot->type === 'ip') {
            unset($data['profile']);
            $data['malware_files'] = array_map(fn (MalwareFile $file) => $file->id, $data['malware_files'] ?? []);
        }
        $snapshot->update(['payload' => $data, 'refreshed_at' => now()]);
    }

    public function key(string $type, string $subject): string
    {
        $ignored = config('security.ignored_ips', []);
        sort($ignored);

        return hash('sha256', json_encode(['detail-v1', $type, $subject, config('app.timezone'), $ignored]));
    }
}
