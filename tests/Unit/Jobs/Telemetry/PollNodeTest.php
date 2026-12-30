<?php

namespace Pterodactyl\Tests\Unit\Jobs\Telemetry;

use Illuminate\Queue\SyncQueue;
use PHPUnit\Framework\TestCase;
use Pterodactyl\Jobs\Telemetry\PollNode;
use Illuminate\Contracts\Queue\ShouldBeUnique;

final class PollNodeTest extends TestCase
{
    public function testWorkerCanRedeliverAnInterruptedReservationOnce(): void
    {
        $job = new PollNode(42, time());
        $queue = new SyncQueue();
        self::assertSame(2, $queue->getJobTries($job));
        self::assertSame('5', $queue->getJobBackoff($job));
        self::assertSame('nodeaevor-telemetry', $job->queue);
        self::assertInstanceOf(ShouldBeUnique::class, $job);
        self::assertSame($job->uniqueId(), (new PollNode(42, time() + 60))->uniqueId());
        self::assertNotSame($job->uniqueId(), (new PollNode(43, time()))->uniqueId());
        self::assertGreaterThan(120 + $job->timeout, $job->uniqueFor);
    }
}
