<?php

namespace Pterodactyl\Services\NodeAevor\Stage18;

final class ResourceSnapshot
{
    // Match the console's five-second deadline. Wings uses its monotonic clock.
    private const STALE_MS = 5000;

    public static function project(int $serverId, array $raw, int $observedAt): array
    {
        $usage = is_array($raw['utilization'] ?? null) ? $raw['utilization'] : [];
        $age = $usage['sample_age_ms'] ?? null;
        $age = is_int($age) && $age >= 0 ? $age : null;
        $status = match (true) {
            !array_key_exists('sample_age_ms', $usage) => 'unknown', // Legacy Wings.
            $age === null => 'unavailable',
            $age >= self::STALE_MS => 'stale',
            default => 'fresh',
        };
        $stats = in_array($status, ['fresh', 'unknown'], true) ? $usage : [];
        $number = static fn ($value) => is_numeric($value) && is_finite((float) $value) && $value >= 0 ? 0 + $value : null;
        $state = $raw['state'] ?? null;

        return [
            'server_id' => $serverId,
            'observed_at' => $observedAt,
            'sample_status' => $status,
            'sample_age_ms' => $age,
            'state' => in_array($state, ['running', 'starting', 'stopping', 'offline', 'stopped'], true) ? $state : null,
            'cpu_percent' => $number($stats['cpu_absolute'] ?? null),
            'memory_bytes' => $number($stats['memory_bytes'] ?? null),
            // Disk usage is a separate filesystem cache, independent of Docker sampling.
            'disk_bytes' => $number($usage['disk_bytes'] ?? null),
            'network_rx_bytes' => $number($stats['network']['rx_bytes'] ?? null),
            'network_tx_bytes' => $number($stats['network']['tx_bytes'] ?? null),
            'uptime_ms' => $number($stats['uptime'] ?? null),
        ];
    }
}
