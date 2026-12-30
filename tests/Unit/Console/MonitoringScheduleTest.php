<?php

namespace Pterodactyl\Tests\Unit\Console;

use Pterodactyl\Tests\TestCase;
use Illuminate\Contracts\Console\Kernel;

final class MonitoringScheduleTest extends TestCase
{
    public function testAnAbandonedMonitoringMutexExpiresBeforeTheMinimumStaleThreshold(): void
    {
        config([
            'nodeaevor.stage11.enabled' => true,
            'nodeaevor.stage13.enabled' => true,
            'nodeaevor.stage14.enabled' => true,
        ]);
        $schedule = $this->app->make(Kernel::class)->resolveConsoleSchedule();
        foreach (['nodeaevor:host-monitoring', 'nodeaevor:incidents'] as $name) {
            $event = collect($schedule->events())->sole(fn ($event) => $event->description === $name);
            self::assertSame('* * * * *', $event->expression);
            self::assertTrue($event->withoutOverlapping);
            self::assertSame(2, $event->expiresAt);
        }
    }
}
