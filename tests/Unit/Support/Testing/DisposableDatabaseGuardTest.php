<?php

namespace Pterodactyl\Tests\Unit\Support\Testing;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Pterodactyl\Support\Testing\DisposableDatabaseGuard;

class DisposableDatabaseGuardTest extends TestCase
{
    private const SAFE = ['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'testing', 'port' => 3306];

    public function testAllowsExactFixture(): void
    {
        DisposableDatabaseGuard::assertSafe('testing', 'mysql', self::SAFE, '1');
        $this->addToAssertionCount(1);
    }

    #[DataProvider('unsafeConfigurations')]
    public function testRejectsUnsafeFixture(string $env, string $connection, array $override, mixed $consent): void
    {
        $this->expectException(\RuntimeException::class);
        DisposableDatabaseGuard::assertSafe($env, $connection, array_replace(self::SAFE, $override), $consent);
    }

    public static function unsafeConfigurations(): array
    {
        return [
            ['production', 'mysql', [], '1'],
            ['testing', 'mysql', [], false],
            ['testing', 'mysql', ['database' => 'customer_testing_prod'], '1'],
            ['testing', 'mysql', ['host' => 'db.example.com'], '1'],
            ['testing', 'mysql', ['host' => ['127.0.0.1']], '1'],
            ['testing', 'mysql', ['url' => 'mysql://example.invalid/testing'], '1'],
            ['testing', 'mysql', ['unix_socket' => '/tmp/mysql.sock'], '1'],
            ['testing', 'mysql', ['read' => ['host' => 'example.invalid']], '1'],
            ['testing', 'mysql', ['write' => ['host' => 'example.invalid']], '1'],
            ['testing', 'sqlite', [], '1'],
            ['testing', 'mysql', ['port' => 0], '1'],
        ];
    }
}
