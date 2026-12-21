<?php

use Pterodactyl\Support\Testing\DisposableDatabaseGuard;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Output\ConsoleOutput;

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/app.php';

/** @var Pterodactyl\Console\Kernel $kernel */
$kernel = $app->make(Kernel::class);

/*
 * Bootstrap the kernel and prepare application for testing.
 */
$kernel->bootstrap();

$output = new ConsoleOutput();

$connection = config('database.default');
try {
    DisposableDatabaseGuard::assertSafe(
        $app->environment(),
        $connection,
        config("database.connections.$connection"),
        getenv('NODEAEVOR_DISPOSABLE_DB'),
    );
} catch (\RuntimeException $exception) {
    $output->writeln('<error>Refusing destructive test setup: ' . $exception->getMessage() . '</error>');
    exit(1);
}

/*
 * Perform database migrations and reseeding before continuing with
 * running the tests.
 */
if (!env('SKIP_MIGRATIONS')) {
    $output->writeln(PHP_EOL . '<info>Refreshing database for Integration tests...</info>');
    if ($kernel->call('migrate:fresh') !== 0) {
        throw new \RuntimeException('Fixture schema migration failed.');
    }

    $output->writeln('<info>Seeding database for Integration tests...</info>' . PHP_EOL);
    if ($kernel->call('db:seed') !== 0) {
        throw new \RuntimeException('Fixture seed failed.');
    }
} else {
    $output->writeln(PHP_EOL . '<comment>Skipping database migrations...</comment>' . PHP_EOL);
}

// A standalone Laravel application was bootstrapped to prepare the fixture.
// Release its global exception/error handlers before PHPUnit snapshots them.
// Each integration test will bootstrap and tear down its own application.
HandleExceptions::flushState();
