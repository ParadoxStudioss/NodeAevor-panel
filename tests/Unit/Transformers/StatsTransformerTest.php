<?php

namespace Pterodactyl\Tests\Unit\Transformers;

use PHPUnit\Framework\TestCase;
use Pterodactyl\Transformers\Api\Client\StatsTransformer;

final class StatsTransformerTest extends TestCase
{
    public function testProcessAgePreservesLegacyAbsenceAndExplicitUnknown(): void
    {
        $transformer = new StatsTransformer();
        $key = 'sample_age_ms_at_fetch';
        self::assertArrayNotHasKey($key, $transformer->transform([])['resources']);
        foreach ([null, '0', -1, 0, 8000] as $age) {
            $resources = $transformer->transform(['utilization' => ['sample_age_ms' => $age]])['resources'];
            self::assertArrayHasKey($key, $resources);
            self::assertSame(is_int($age) && $age >= 0 ? $age : null, $resources[$key]);
        }
    }
}
