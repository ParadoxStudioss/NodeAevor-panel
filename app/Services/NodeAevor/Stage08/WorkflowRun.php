<?php

declare(strict_types=1);

namespace Pterodactyl\Services\NodeAevor\Stage08;

use InvalidArgumentException;
use LogicException;

/**
 * Deterministic, event-sourced execution state. No remote effects or authority.
 * A trusted storage adapter MUST serialize transitions with a run-level lock or
 * compare-and-swap revision, persist claims before dispatch, and reauthorize at
 * dispatch. The caller must enforce effect timeouts and per-server operation locks.
 * An expired/uncertain claim halts the run rather than risking duplicate effects.
 */
final class WorkflowRun
{
    private const TERMINAL = ['success', 'failure', 'true', 'false', 'skipped'];
    private const MAX_EVENTS = 512;
    private array $nodes;
    private array $incoming = [];
    private array $states = [];
    private array $events = [];
    private int $now;
    private ?string $halt = null;
    private string $digest;

    private function __construct(WorkflowDefinition $definition, private readonly string $id, private readonly int $created)
    {
        if (!preg_match('/\A[a-f0-9]{32}\z/D', $id) || $created < 0 || $created > PHP_INT_MAX - 1000000) {
            throw new InvalidArgumentException('Invalid run identity or time.');
        }
        $export = $definition->exportPrivate();
        $this->digest = hash('sha256', json_encode($export, JSON_THROW_ON_ERROR));
        $this->nodes = array_column($export['nodes'], null, 'id');
        foreach ($this->nodes as $id => $node) {
            $this->states[$id] = ['state' => 'pending', 'attempt' => 0, 'until' => null, 'token' => null];
            $this->incoming[$id] = [];
        }
        foreach ($export['edges'] as $edge) {
            $this->incoming[$edge['to']][] = $edge;
        }
        $this->now = $created;
        $this->settle();
    }

    public static function start(WorkflowDefinition $definition, string $id, int $created): self
    {
        return new self($definition, $id, $created);
    }

    /** Trusted journal only. Bind to the exact normalized workflow revision. */
    public static function restore(WorkflowDefinition $definition, array $journal): self
    {
        if (array_keys($journal) !== ['version', 'run', 'created', 'digest', 'events'] || $journal['version'] !== 1 || !is_string($journal['run']) || !is_int($journal['created']) || !is_string($journal['digest']) || !is_array($journal['events']) || !array_is_list($journal['events']) || count($journal['events']) > self::MAX_EVENTS) {
            throw new InvalidArgumentException('Invalid workflow journal.');
        }
        $run = self::start($definition, $journal['run'], $journal['created']);
        if (!hash_equals($run->digest, $journal['digest'])) {
            throw new InvalidArgumentException('Workflow revision changed.');
        }
        foreach ($journal['events'] as $event) {
            if (!is_array($event)) {
                throw new InvalidArgumentException('Invalid journal event.');
            }
            $run->record($event);
        }
        return $run;
    }

    public function journal(): array
    {
        return ['version' => 1, 'run' => $this->id, 'created' => $this->created, 'digest' => $this->digest, 'events' => $this->events];
    }

    /** Redacted status only; no node configuration or dispatch token. */
    public function status(): array
    {
        $states = [];
        foreach ($this->states as $id => $state) {
            $states[$id] = ['state' => $state['state'], 'attempt' => $state['attempt'], 'until' => $state['until']];
        }
        $terminal = !array_filter($states, static fn (array $s): bool => !in_array($s['state'], self::TERMINAL, true));
        $failed = in_array('failure', array_column($states, 'state'), true);
        return ['revision' => count($this->events), 'state' => $this->halt ?? ($terminal ? ($failed ? 'completed_with_failure' : 'completed') : 'active'), 'nodes' => $states];
    }

    /** Advance delays or detect abandoned dispatches; no busy-wait or sleeping. */
    public function tick(int $now): void
    {
        $this->checkTime($now);
        if ($this->halt !== null) {
            return;
        }
        foreach ($this->states as $s) {
            if (in_array($s['state'], ['waiting', 'claimed'], true) && $s['until'] <= $now) {
                $this->record(['type' => 'tick', 'at' => $now]);
                return;
            }
        }
    }

    /** Claim a ready effect. Persist journal atomically BEFORE performing it. */
    public function claim(string $node, int $now): array
    {
        $this->checkTime($now);
        // Do not allow time to advance past another claim's deadline without
        // first durably reconciling it. Expired delays likewise require tick.
        $this->requireCurrent($now);
        $token = bin2hex(random_bytes(16));
        $this->record(['type' => 'claim', 'at' => $now, 'node' => $node, 'token' => $token]);
        return ['token' => $token, 'attempt' => $this->states[$node]['attempt'], 'deadline' => $this->states[$node]['until'], 'node' => $this->nodes[$node]];
    }

    /**
     * Complete a dispatch using its exact receipt. no_effect is a definitive,
     * reviewed adapter result proving no side effect occurred; only that result
     * is eligible for retry. Unknown or revoked authorization halts all dispatch.
     */
    public function finish(string $node, string $token, string $outcome, int $now): void
    {
        $this->record(['type' => 'finish', 'at' => $now, 'node' => $node, 'token' => $token, 'outcome' => $outcome]);
    }

    public function cancel(int $now): void
    {
        $this->record(['type' => 'cancel', 'at' => $now]);
    }

    private function checkTime(int $now): void
    {
        if ($now < $this->now || $now > PHP_INT_MAX - 1000000) {
            throw new InvalidArgumentException('Invalid workflow transition time.');
        }
    }

    private function requireCurrent(int $now): void
    {
        foreach ($this->states as $s) {
            if (in_array($s['state'], ['waiting', 'claimed'], true) && $s['until'] <= $now) {
                throw new LogicException('Advance or reconcile expired transitions first.');
            }
        }
    }

    private function record(array $event): void
    {
        $type = $event['type'] ?? null;
        $keys = match ($type) {
            'claim' => ['type', 'at', 'node', 'token'],
            'finish' => ['type', 'at', 'node', 'token', 'outcome'],
            'tick', 'cancel' => ['type', 'at'],
            default => throw new InvalidArgumentException('Unknown journal event.'),
        };
        if (array_keys($event) !== $keys || !is_int($event['at']) || count($this->events) >= self::MAX_EVENTS || $this->halt !== null) {
            throw new LogicException('Invalid or halted workflow transition.');
        }
        $at = $event['at'];
        $this->checkTime($at);
        if ($type === 'claim' || $type === 'finish') {
            $id = $event['node'];
            $token = $event['token'];
            if (!is_string($id) || !isset($this->states[$id]) || !is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/D', $token)) {
                throw new InvalidArgumentException('Invalid dispatch reference.');
            }
            $s = &$this->states[$id];
            $node = $this->nodes[$id];
            if ($type === 'claim') {
                $this->requireCurrent($at);
                if ($s['state'] !== 'ready' || $node['kind'] === 'delay' || $s['attempt'] >= $node['max_attempts']) {
                    throw new LogicException('Node is not claimable.');
                }
                $s = ['state' => 'claimed', 'attempt' => $s['attempt'] + 1, 'until' => $at + $node['timeout_seconds'], 'token' => $token];
            } else {
                if ($s['state'] !== 'claimed' || !hash_equals($s['token'], $token)) {
                    throw new LogicException('Stale or unknown dispatch receipt.');
                }
                $outcome = $event['outcome'];
                $valid = $node['kind'] === 'condition' ? ['true', 'false', 'denied', 'unknown', 'no_effect'] : ['success', 'failure', 'denied', 'unknown', 'no_effect'];
                if (!in_array($outcome, $valid, true)) {
                    throw new InvalidArgumentException('Invalid node outcome.');
                }
                if ($at >= $s['until']) {
                    $outcome = 'unknown';
                }
                if ($outcome === 'unknown' || $outcome === 'denied') {
                    $otherClaims = count(array_filter($this->states, static fn(array $state):bool=>$state['state']==='claimed')) > 1;
                    $this->halt = $outcome === 'unknown' || $otherClaims ? 'unknown_reconcile' : 'authorization_denied';
                    $s['state'] = $outcome;
                } elseif ($outcome === 'no_effect') {
                    if ($node['kind'] === 'condition') {
                        $this->halt = count(array_filter($this->states, static fn(array $state):bool=>$state['state']==='claimed')) > 1 ? 'unknown_reconcile' : 'condition_unavailable';
                        $s['state'] = 'failure';
                    } else {
                        $s['state'] = $s['attempt'] < $node['max_attempts'] ? 'ready' : 'failure';
                    }
                } else {
                    $s['state'] = $outcome;
                }
                $s['until'] = null;
                $s['token'] = null;
            }
            unset($s);
        } elseif ($type === 'tick') {
            $due = false;
            foreach ($this->states as &$s) {
                if (in_array($s['state'], ['waiting', 'claimed'], true) && $s['until'] <= $at) {
                    $due = true;
                    if ($s['state'] === 'claimed') {
                        $this->halt = 'unknown_reconcile';
                        $s['state'] = 'unknown';
                    } else {
                        $s['state'] = 'success';
                    }
                    $s['until'] = null;
                    $s['token'] = null;
                }
            }
            unset($s);
            if (!$due) {
                throw new LogicException('No due transitions.');
            }
        } else {
            if ($this->status()['state'] !== 'active') {
                throw new LogicException('Run is not active.');
            }
            $this->halt = in_array('claimed', array_column($this->states, 'state'), true) ? 'cancelled_reconcile' : 'cancelled';
        }
        $this->now = $at;
        $this->events[] = $event;
        $this->settle();
    }

    private function settle(): void
    {
        if ($this->halt !== null) {
            return;
        }
        // Iterate because skipped nodes can propagate through an arbitrary DAG.
        do {
            $changed = false;
            foreach ($this->nodes as $id => $node) {
                if ($this->states[$id]['state'] !== 'pending') {
                    continue;
                }
                $matches = 0;
                $incoming = $this->incoming[$id];
                foreach ($incoming as $edge) {
                    $state = $this->states[$edge['from']]['state'];
                    if (!in_array($state, self::TERMINAL, true)) {
                        continue 2;
                    }
                    if ($state !== 'skipped' && ($edge['on'] === $state || $edge['on'] === 'always')) {
                        ++$matches;
                    }
                }
                $ready = $incoming === [] || ($node['join'] === 'all' ? $matches === count($incoming) : $matches > 0);
                if (!$ready) {
                    $this->states[$id]['state'] = 'skipped';
                } elseif ($node['kind'] === 'delay') {
                    $this->states[$id]['state'] = 'waiting';
                    $this->states[$id]['until'] = $this->now + $node['config']['seconds'];
                } else {
                    $this->states[$id]['state'] = 'ready';
                }
                $changed = true;
            }
        } while ($changed);
    }
}
