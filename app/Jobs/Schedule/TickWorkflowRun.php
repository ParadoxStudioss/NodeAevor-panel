<?php

declare(strict_types=1);
namespace Pterodactyl\Jobs\Schedule;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowExecutor;

/** A bounded continuation chain; the minute scheduler recovers lost jobs. */
final class TickWorkflowRun implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Queueable;

    public int $tries = 1;
    public int $uniqueFor = 120;

    public function __construct(public string $id)
    {
        $this->queue = 'standard';
    }

    public function uniqueId(): string { return $this->id; }

    public static function supportsContinuation(string $driver): bool
    {
        return in_array($driver, ['database', 'redis', 'beanstalkd', 'sqs'], true);
    }

    public function handle(WorkflowExecutor $executor): void
    {
        if (!config('nodeaevor.stage08.workflow_runtime', false)) { return; }
        $executor->advance($this->id);
        $connection = $this->connection ?? config('queue.default');
        $driver = config('queue.connections.' . $connection . '.driver');
        // Never recursively dispatch on synchronous drivers. Persisted state and
        // the cron recovery poll remain authoritative if enqueueing fails.
        if (is_string($driver) && self::supportsContinuation($driver) && $executor->needsTick($this->id)) {
            dispatch((new self($this->id))->onConnection($connection)->delay(5));
        }
    }
}
