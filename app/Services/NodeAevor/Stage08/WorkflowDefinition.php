<?php

declare(strict_types=1);

namespace Pterodactyl\Services\NodeAevor\Stage08;

use InvalidArgumentException;
use JsonException;

/**
 * Side-effect-free, versioned workflow definition and dry-run compiler.
 *
 * This is NOT an executor, an authorization decision, or an HTTP client. A later
 * adapter must resolve server/endpoint references and reauthorize at effect time.
 * Never pass a definition or its private payload directly to an activity log.
 */
final class WorkflowDefinition
{
    public const MAX_BYTES = 65536;
    public const MAX_NODES = 64;
    public const MAX_EDGES = 128;
    public const MAX_FANOUT = 8;
    public const MAX_DELAY_SECONDS = 3600;
    public const MAX_TOTAL_DELAY_SECONDS = 86400;

    private const SERVER_ACTIONS = ['command', 'power', 'backup', 'maintenance', 'update_request'];
    private const NODE_KINDS = ['command', 'power', 'backup', 'maintenance', 'update_request', 'notification', 'http', 'delay', 'condition'];

    private function __construct(
        private readonly array $nodes,
        private readonly array $edges,
        private readonly array $levels,
    ) {
    }

    public static function fromJson(string $json): self
    {
        if (strlen($json) > self::MAX_BYTES) {
            self::reject('Definition exceeds the byte limit.');
        }
        try {
            $decoded = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            self::reject('Definition is not valid JSON.');
        }
        if (!is_array($decoded)) {
            self::reject('Definition must be an object.');
        }
        return self::fromArray($decoded);
    }

    public static function fromArray(array $definition): self
    {
        // Bound list lengths before iterating and reject unknown keys, including
        // user-supplied permissions, URLs, credentials or arbitrary code fields.
        self::fields($definition, ['version', 'nodes', 'edges']);
        if ($definition['version'] !== 1) {
            self::reject('Unsupported workflow version.');
        }
        $rawNodes = $definition['nodes'];
        $rawEdges = $definition['edges'];
        if (!is_array($rawNodes) || !array_is_list($rawNodes) || count($rawNodes) < 1 || count($rawNodes) > self::MAX_NODES) {
            self::reject('Invalid workflow node count.');
        }
        if (!is_array($rawEdges) || !array_is_list($rawEdges) || count($rawEdges) > self::MAX_EDGES) {
            self::reject('Invalid workflow edge count.');
        }

        $nodes = [];
        $delay = 0;
        foreach ($rawNodes as $node) {
            if (!is_array($node)) {
                self::reject('Invalid workflow node.');
            }
            self::fields($node, ['id', 'kind', 'config'], ['timeout_seconds', 'max_attempts', 'join']);
            $id = self::identifier($node['id']);
            if (isset($nodes[$id])) {
                self::reject('Duplicate node identifier.');
            }
            $kind = $node['kind'];
            if (!is_string($kind) || !in_array($kind, self::NODE_KINDS, true) || !is_array($node['config'])) {
                self::reject('Unsupported node kind or configuration.');
            }
            $config = self::config($kind, $node['config']);
            if ($kind === 'delay') {
                $delay += $config['seconds'];
                if ($delay > self::MAX_TOTAL_DELAY_SECONDS) {
                    self::reject('Workflow exceeds its total delay budget.');
                }
            }
            $timeout = self::integer($node['timeout_seconds'] ?? 60, 1, 900);
            $attempts = self::integer($node['max_attempts'] ?? 1, 1, 3);
            if (in_array($kind, ['delay', 'condition'], true) && $attempts !== 1) {
                self::reject('Control-flow nodes cannot be retried.');
            }
            $join = $node['join'] ?? 'all';
            if (!in_array($join, ['all', 'any'], true)) {
                self::reject('Invalid join policy.');
            }
            $nodes[$id] = ['id' => $id, 'kind' => $kind, 'config' => $config, 'timeout_seconds' => $timeout, 'max_attempts' => $attempts, 'join' => $join];
        }
        ksort($nodes, SORT_STRING);

        $edges = [];
        $incoming = array_fill_keys(array_keys($nodes), 0);
        $outgoing = array_fill_keys(array_keys($nodes), []);
        $seen = [];
        foreach ($rawEdges as $edge) {
            if (!is_array($edge)) {
                self::reject('Invalid workflow edge.');
            }
            self::fields($edge, ['from', 'to', 'on']);
            $from = self::identifier($edge['from']);
            $to = self::identifier($edge['to']);
            if (!isset($nodes[$from], $nodes[$to]) || $from === $to) {
                self::reject('Edge references an unknown or identical node.');
            }
            $on = $edge['on'];
            $valid = match ($nodes[$from]['kind']) {
                'condition' => ['true', 'false'],
                'delay' => ['success', 'failure', 'always'],
                default => ['success', 'failure', 'always'],
            };
            if (!is_string($on) || !in_array($on, $valid, true)) {
                self::reject('Invalid edge outcome for node kind.');
            }
            // Exactly one edge between a pair. This avoids ambiguous OR/AND
            // combinations at a join and simplifies deterministic replay.
            if (isset($seen[$from][$to])) {
                self::reject('Duplicate edge between nodes.');
            }
            $seen[$from][$to] = true;
            $outgoing[$from][] = $to;
            if (count($outgoing[$from]) > self::MAX_FANOUT) {
                self::reject('Workflow fanout limit exceeded.');
            }
            ++$incoming[$to];
            $edges[] = ['from' => $from, 'to' => $to, 'on' => $on];
        }
        usort($edges, static fn (array $a, array $b): int => [$a['from'], $a['to'], $a['on']] <=> [$b['from'], $b['to'], $b['on']]);

        // Both branches must be explicit, preventing a silently dropped outcome.
        $outcomes = [];
        foreach ($edges as $edge) {
            $outcomes[$edge['from']][$edge['on']] = true;
        }
        foreach ($nodes as $id => $node) {
            if ($node['kind'] === 'condition' && (!isset($outcomes[$id]['true']) || !isset($outcomes[$id]['false']))) {
                self::reject('Condition must define true and false branches.');
            }
        }

        // Kahn topological sort. One entry point makes disconnected components
        // invalid. Each wave is a dependency level, not a promise of concurrency.
        $ready = array_keys(array_filter($incoming, static fn (int $n): bool => $n === 0));
        if (count($ready) !== 1) {
            self::reject('Workflow requires exactly one entry node.');
        }
        $levels = [];
        $visited = 0;
        while ($ready !== []) {
            sort($ready, SORT_STRING);
            $levels[] = $ready;
            $visited += count($ready);
            $next = [];
            foreach ($ready as $id) {
                foreach ($outgoing[$id] as $target) {
                    if (--$incoming[$target] === 0) {
                        $next[] = $target;
                    }
                }
            }
            $ready = $next;
        }
        if ($visited !== count($nodes)) {
            self::reject('Workflow contains a cycle or unreachable node.');
        }

        return new self($nodes, $edges, $levels);
    }

    /**
     * Structural preview only. No configuration strings, endpoints, credentials,
     * command contents, conditions or message content are returned. The caller
     * must authorize even this metadata before exposing it to an actor.
     */
    public function dryRun(): array
    {
        $steps = [];
        foreach ($this->nodes as $id => $node) {
            $kind = $node['kind'];
            $config = $node['config'];
            $permission = match ($kind) {
                'command' => 'control.console',
                'power' => 'control.' . $config['signal'],
                'backup' => 'backup.create',
                // No existing permission is silently repurposed for these.
                'maintenance', 'update_request', 'notification', 'http', 'condition' => null,
                default => null,
            };
            $steps[] = [
                'id' => $id,
                'kind' => $kind,
                'join' => $node['join'],
                'timeout_seconds' => $node['timeout_seconds'],
                'max_attempts' => $node['max_attempts'],
                'required_stock_permission' => $permission,
                'requires_runtime_authorization' => $kind !== 'delay',
                'requires_registered_policy' => !in_array($kind, ['command', 'power', 'backup', 'delay'], true),
                'requires_idempotency_review' => $node['max_attempts'] > 1,
                'target_scope' => in_array($kind, self::SERVER_ACTIONS, true) || $kind === 'condition' ? 'server_reference' : null,
            ];
        }
        return [
            'version' => 1,
            'mode' => 'structural_preview_only',
            'execution_authorized' => false,
            'effects_performed' => 0,
            'entry' => $this->levels[0][0],
            'levels' => $this->levels,
            'steps' => $steps,
            'edges' => $this->edges,
        ];
    }

    /**
     * Normalized import/export payload. Contains private configuration; only
     * explicitly authorized storage/export code may consume this. Never use as
     * a log, activity event, public preview or unfiltered API response.
     * Only normalized fields (not the original JSON) may reach any executor.
     */
    public function exportPrivate(): array
    {
        return ['version' => 1, 'nodes' => array_values($this->nodes), 'edges' => $this->edges];
    }

    private static function config(string $kind, array $config): array
    {
        switch ($kind) {
            case 'command':
                self::fields($config, ['server', 'command']);
                return ['server' => self::server($config['server']), 'command' => self::text($config['command'], 512)];
            case 'power':
                self::fields($config, ['server', 'signal']);
                if (!in_array($config['signal'], ['start', 'stop', 'restart'], true)) {
                    self::reject('Unsupported power signal.');
                }
                return ['server' => self::server($config['server']), 'signal' => $config['signal']];
            case 'backup':
                self::fields($config, ['server'], ['label']);
                return ['server' => self::server($config['server'])] + (isset($config['label']) ? ['label' => self::text($config['label'], 100)] : []);
            case 'maintenance':
            case 'update_request':
                self::fields($config, ['server', 'policy']);
                return ['server' => self::server($config['server']), 'policy' => self::identifier($config['policy'])];
            case 'notification':
                self::fields($config, ['template', 'destination']);
                return ['template' => self::identifier($config['template']), 'destination' => self::identifier($config['destination'])];
            case 'http':
                // Only an operator-registered endpoint and request template can
                // be referenced. A future adapter must enforce SSRF policy on
                // DNS, redirects, scheme, port and every actual connection.
                self::fields($config, ['endpoint', 'template']);
                return ['endpoint' => self::identifier($config['endpoint']), 'template' => self::identifier($config['template'])];
            case 'delay':
                self::fields($config, ['seconds']);
                return ['seconds' => self::integer($config['seconds'], 1, self::MAX_DELAY_SECONDS)];
            case 'condition':
                self::fields($config, ['server', 'field', 'operator', 'value']);
                if ($config['field'] !== 'server_state' || !in_array($config['operator'], ['eq', 'neq'], true)
                    || !in_array($config['value'], ['offline', 'starting', 'running', 'stopping'], true)) {
                    self::reject('Unsupported condition predicate.');
                }
                return ['server' => self::server($config['server']), 'field' => $config['field'], 'operator' => $config['operator'], 'value' => $config['value']];
            default:
                self::reject('Unsupported node configuration.');
        }
    }

    private static function fields(array $value, array $required, array $optional = []): void
    {
        foreach ($required as $field) {
            if (!array_key_exists($field, $value)) {
                self::reject('Missing required workflow field.');
            }
        }
        foreach (array_keys($value) as $field) {
            if (!in_array($field, $required, true) && !in_array($field, $optional, true)) {
                self::reject('Unknown workflow field.');
            }
        }
        // Null is not a substitute for an explicit typed field.
        foreach ($value as $item) {
            if ($item === null) {
                self::reject('Null workflow fields are not supported.');
            }
        }
    }

    private static function identifier(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/\A[a-z][a-z0-9_-]{0,47}\z/D', $value)) {
            self::reject('Invalid workflow identifier.');
        }
        return $value;
    }

    private static function server(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $value)) {
            self::reject('Invalid server reference.');
        }
        return $value;
    }

    private static function text(mixed $value, int $max): string
    {
        if (!is_string($value) || strlen($value) > $max || trim($value) === '' || !preg_match('//u', $value) || preg_match('/[\p{Cc}\p{Cf}]/u', $value)) {
            self::reject('Invalid workflow text.');
        }
        return $value;
    }

    private static function integer(mixed $value, int $min, int $max): int
    {
        if (!is_int($value) || $value < $min || $value > $max) {
            self::reject('Workflow numeric limit exceeded.');
        }
        return $value;
    }

    private static function reject(string $message): never
    {
        // Deliberately never echo untrusted input or command payloads.
        throw new InvalidArgumentException($message);
    }
}
