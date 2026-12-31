<?php

namespace Pterodactyl\Services\NodeAevor\Stage12;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pterodactyl\Models\Node;
use Pterodactyl\Services\NodeAevor\Stage11\Monitor;

/** Host measurements only. Daemon reachability and server reservations are separate. */
final class AdminNodeMetrics
{
    public static function for(Node $node, mixed $capability = null): array
    {
        $view = [
            'enabled' => Monitor::enabled(),
            'observed_at' => null,
            'expires_in' => null,
            'cpu' => null,
            'memory' => null,
            'filesystem' => null,
            'shared_queue' => (bool) config('nodeaevor.stage11.shared_queue'),
            'can_sample' => false,
        ];
        if (!$view['enabled']) {
            return $view + ['state' => 'disabled'];
        }
        if ($node->scheme !== 'https') {
            return $view + ['state' => 'https_required'];
        }
        if ($capability === 'disabled' || $capability === 'unsupported') {
            return $view + ['state' => 'wings_'.$capability];
        }
        if (!Schema::hasTable('nodeaevor_node_health')) {
            return $view + ['state' => 'schema'];
        }

        $now = time();
        $row = DB::table('nodeaevor_node_health')->where('node_id', $node->id)->first();
        $bound = $row && $row->binding === Monitor::binding($node);
        $view['can_sample'] = !$bound || (int) $row->next_poll <= $now;
        if (!$bound) {
            return $view + ['state' => $row ? 'reconfigured' : 'pending'];
        }

        $observed = (int) $row->observed_at;
        $deadline = $observed + Monitor::stale();
        if ($observed > $now || $deadline <= $now) {
            return $view + ['state' => 'overdue'];
        }
        if ($row->outcome !== 'ok') {
            return $view + ['state' => match ($row->outcome) {
                'configuration' => 'configuration',
                'auth' => 'auth',
                default => 'probe_failed',
            }];
        }
        if ($row->mode !== 'fork') {
            return $view + ['state' => match (true) {
                $row->mode === 'unsupported' => 'unsupported',
                $capability === 'nodeaevor.telemetry.v1' => 'awaiting_probe',
                default => 'inventory_only',
            }];
        }

        $sample = Monitor::decode($row->sample);
        $metrics = Monitor::decode($row->metrics);
        $expires = Monitor::expiresAt($observed, $sample, $metrics, $now);
        if ($expires <= $now) {
            return $view + ['state' => 'invalid_sample'];
        }
        foreach (['cpu', 'memory', 'filesystem'] as $name) {
            $ratio = $metrics['ratios'][$name] ?? null;
            if (is_numeric($ratio['used'] ?? null) && is_numeric($ratio['total'] ?? null)
                && $ratio['used'] >= 0 && $ratio['total'] > 0 && $ratio['used'] <= $ratio['total']) {
                $view[$name] = round(100 * $ratio['used'] / $ratio['total'], 1);
            }
        }
        $view['observed_at'] = $sample['sampled_at'];
        $view['expires_in'] = $expires - $now;

        return $view + ['state' => $view['cpu'] === null ? 'no_cpu_delta' : 'measured'];
    }
}
