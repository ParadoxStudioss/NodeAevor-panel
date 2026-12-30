<?php

namespace Pterodactyl\Tests\Unit\Services\NodeAevor;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Services\NodeAevor\Stage18\ResourceSnapshot;

final class ResourceSnapshotTest extends TestCase
{
    private function reading(array $age): array
    {
        return ResourceSnapshot::project(8, [
            'state' => 'running',
            'utilization' => $age + [
                'cpu_absolute' => 0,
                'memory_bytes' => 12,
                'disk_bytes' => 123,
                'network' => ['rx_bytes' => 54, 'tx_bytes' => 0],
                'uptime' => 245,
            ],
        ], 100);
    }

    public function testLegacySnapshotsKeepReadingsWithoutClaimingFreshness(): void
    {
        $snapshot = $this->reading([]);
        self::assertSame('unknown', $snapshot['sample_status']);
        self::assertNull($snapshot['sample_age_ms']);
        self::assertSame(12, $snapshot['memory_bytes']);
    }

    public function testFreshSamplePreservesZeroes(): void
    {
        foreach ([0, 4999] as $age) {
            $snapshot = $this->reading(['sample_age_ms' => $age]);
            self::assertSame('fresh', $snapshot['sample_status']);
            self::assertSame(0, $snapshot['cpu_percent']);
            self::assertSame(0, $snapshot['network_tx_bytes']);
        }
    }

    public function testMissingInvalidOrStaleSampleRetainsIndependentDiskAndPowerState(): void
    {
        foreach ([null, -1, '0', false, 5000, 8500] as $age) {
            $snapshot = $this->reading(['sample_age_ms' => $age]);
            self::assertSame(is_int($age) && $age >= 5000 ? 'stale' : 'unavailable', $snapshot['sample_status']);
            self::assertSame('running', $snapshot['state']);
            self::assertSame(123, $snapshot['disk_bytes']);
            foreach (['cpu_percent', 'memory_bytes', 'network_tx_bytes', 'network_rx_bytes', 'uptime_ms'] as $key) {
                self::assertNull($snapshot[$key]);
            }
        }
    }
}
