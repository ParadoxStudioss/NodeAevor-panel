<?php

namespace Pterodactyl\Support\Testing;

/** Guard for destructive development tests, not a production migration tool. */
final class DisposableDatabaseGuard
{
    public static function assertSafe(mixed $environment, mixed $connection, mixed $config, mixed $consent, string $database = 'testing'): void
    {
        if ($environment !== 'testing' || $consent !== '1') {
            throw new \RuntimeException('Testing environment and explicit disposable database consent are required.');
        }
        if (!in_array($connection, ['mysql', 'mariadb'], true) || !is_array($config) || ($config['driver'] ?? null) !== $connection) {
            throw new \RuntimeException('Only a direct MySQL or MariaDB fixture connection is allowed.');
        }
        if (!in_array($database, ['testing', 'nodeaevor_migration_source', 'nodeaevor_migration_target'], true)
            || ($config['database'] ?? null) !== $database
            || ($config['host'] ?? null) !== '127.0.0.1'
            || !empty($config['url']) || !empty($config['unix_socket']) || !empty($config['read']) || !empty($config['write'])) {
            throw new \RuntimeException('Expected an exact disposable schema on IPv4 loopback without URL, socket or alternate hosts.');
        }
        $port = filter_var($config['port'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        if ($port === false) {
            throw new \RuntimeException('A valid fixture port is required.');
        }
    }
}
