<?php
// This process test must run against a fresh disposable CI schema, never an installation.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Support\Testing\DisposableDatabaseGuard;
use Symfony\Component\Process\Process;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (getenv('GITHUB_ACTIONS') !== 'true') { throw new RuntimeException('CI only.'); }
$connection = config('database.default');
DisposableDatabaseGuard::assertSafe($app->environment(), $connection, config("database.connections.$connection"), getenv('NODEAEVOR_DISPOSABLE_DB'));
$service = app(OwnershipService::class);
if (($argv[1] ?? '') === 'worker') {
    $i = (int) ($argv[2] ?? 0);
    if (!in_array($i, [1, 2], true)) { exit(4); }
    $token = trim(stream_get_contents(STDIN));
    try {
        $service->claim($token, ['email' => "race$i@example.test", 'username' => "raceowner$i", 'name_first' => 'Race', 'name_last' => 'Fixture'], 'Synthetic-Race-Password!');
        exit(0);
    } catch (DisplayException) { exit(3); }
}
if (DB::table('users')->exists() || DB::table('nodeaevor_owner_events')->exists()) { throw new RuntimeException('Fresh fixture required.'); }
$token = $service->issueFreshClaim(true);
$workers = [];
for ($i = 1; $i <= 2; $i++) {
    $p = new Process([PHP_BINARY, __FILE__, 'worker', (string) $i]);
    $p->setInput($token)->setTimeout(40);
    $p->start();
    $workers[] = $p;
}
$codes = [];
foreach ($workers as $worker) { $codes[] = $worker->wait(); }
sort($codes);
if ($codes !== [0, 3] || DB::table('users')->count() !== 1 || DB::table('nodeaevor_owner_events')->count() !== 1
    || DB::table('nodeaevor_ownership')->value('claim_hash') !== null) {
    throw new RuntimeException('Concurrent ownership claim failed: worker exit codes ' . implode(',', $codes));
}
echo "Two-process concurrent claim: exactly one Owner, one refusal, one audit event, no retained token.\n";
