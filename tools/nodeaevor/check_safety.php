<?php

namespace Illuminate\Console {
    class Command {
        public const FAILURE = 1;
        public array $messages = [];
        public function error($message) { $this->messages[] = $message; }
    }
}
namespace {
    require __DIR__ . '/../../app/Support/Testing/DisposableDatabaseGuard.php';
    require __DIR__ . '/../../app/Console/Commands/UpgradeCommand.php';
    use Pterodactyl\Support\Testing\DisposableDatabaseGuard as Guard;
    use Pterodactyl\Console\Commands\UpgradeCommand;
    $base = ['driver' => 'mysql', 'database' => 'testing', 'host' => '127.0.0.1', 'port' => '3306'];
    $pass = 0;
    Guard::assertSafe('testing', 'mysql', $base, '1'); $pass++;
    $maria = array_replace($base, ['driver' => 'mariadb']);
    Guard::assertSafe('testing', 'mariadb', $maria, '1'); $pass++;
    foreach (['nodeaevor_migration_source', 'nodeaevor_migration_target'] as $schema) {
        Guard::assertSafe('testing', 'mysql', array_replace($base, ['database' => $schema]), '1', $schema); $pass++;
    }
    $bad = [
        ['production', 'mysql', [], '1'], ['testing', 'mysql', [], false],
        ['testing', 'mysql', ['database' => 'prod_testing'], '1'],
        ['testing', 'mysql', ['host' => 'localhost'], '1'],
        ['testing', 'mysql', ['host' => '10.0.0.2'], '1'],
        ['testing', 'mysql', ['host' => ['127.0.0.1']], '1'],
        ['testing', 'mysql', ['url' => 'mysql://example.invalid/testing'], '1'],
        ['testing', 'mysql', ['unix_socket' => '/tmp/mysql.sock'], '1'],
        ['testing', 'mysql', ['read' => ['host' => 'example.invalid']], '1'],
        ['testing', 'mysql', ['write' => ['host' => 'example.invalid']], '1'],
        ['testing', 'mysql', ['port' => 65536], '1'],
        ['testing', 'mysql', ['port' => 'abc'], '1'],
        ['testing', 'sqlite', [], '1'], ['testing', 'mysql', ['driver' => 'mariadb'], '1'],
    ];
    foreach ($bad as $i => [$env, $conn, $over, $consent]) {
        try { Guard::assertSafe($env, $conn, array_replace($base, $over), $consent); }
        catch (\RuntimeException) { $pass++; continue; }
        throw new \RuntimeException('Unsafe case accepted: ' . $i);
    }
    $cmd = new UpgradeCommand();
    if ($cmd->handle() !== 1 || count($cmd->messages) !== 1) { throw new \RuntimeException('Updater did not fail closed.'); }
    $pass++;
    echo "$pass isolated PHP safety checks passed\n";
}
