<?php
// This helper must never be executed against customer data. It creates synthetic rows only.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Pterodactyl\Models\ApiKey;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\Permission;
use Pterodactyl\Support\Testing\DisposableDatabaseGuard;
use Pterodactyl\Tests\Traits\Integration\CreatesTestModels;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$mode = $argv[1] ?? '';
if (!in_array($mode, ['seed', 'verify-source', 'verify-target'], true)) {
    throw new RuntimeException('Invalid fixture mode.');
}
$schema = $mode === 'verify-target' ? 'nodeaevor_migration_target' : 'nodeaevor_migration_source';
$connection = config('database.default');
DisposableDatabaseGuard::assertSafe($app->environment(), $connection, config("database.connections.$connection"), getenv('NODEAEVOR_DISPOSABLE_DB'), $schema);
if ($mode === 'seed') {
    if (User::query()->exists() || Node::query()->exists() || Server::query()->exists()) {
        throw new RuntimeException('Fixture must start empty.');
    }
    $owner = User::factory()->admin()->create(['email' => 'nodeaevor-owner@example.com', 'password' => Hash::make('synthetic-fixture-only')]);
    $builder = new class { use CreatesTestModels; };
    $server = $builder->createServerModel(['owner_id' => $owner->id, 'name' => 'NodeAevor disposable server']);
    $server->node->update(['fqdn' => 'nodeaevor-fixture.invalid']);
    $subuser = User::factory()->create(['email' => 'nodeaevor-subuser@example.com']);
    Subuser::factory()->create(['server_id' => $server->id, 'user_id' => $subuser->id, 'permissions' => [Permission::ACTION_WEBSOCKET_CONNECT]]);
    ApiKey::factory()->create(['user_id' => $owner->id, 'key_type' => ApiKey::TYPE_ACCOUNT, 'identifier' => ApiKey::generateTokenIdentifier(ApiKey::TYPE_ACCOUNT), 'token' => Crypt::encrypt('synthetic-fixture-api-token')]);
    echo "Synthetic fixture seeded\n";
    exit(0);
}
$owner = User::query()->where('email', 'nodeaevor-owner@example.com')->sole();
$server = Server::query()->where('owner_id', $owner->id)->sole();
$subuser = Subuser::query()->where('server_id', $server->id)->sole();
$key = ApiKey::query()->where('user_id', $owner->id)->sole();
if (!$owner->root_admin || !Hash::check('synthetic-fixture-only', $owner->password)
    || Crypt::decrypt($key->token) !== 'synthetic-fixture-api-token'
    || strlen(Crypt::decrypt($server->node->daemon_token)) !== Node::DAEMON_TOKEN_LENGTH
    || $server->allocation->server_id !== $server->id
    || !in_array(Permission::ACTION_WEBSOCKET_CONNECT, $subuser->permissions, true)) {
    throw new RuntimeException('Fixture ownership, credential or allocation verification failed.');
}
// Do not output keys, credential hashes or data. The dump comparison is performed privately.
echo "Synthetic account, API credential, node credential, server and subuser checks passed\n";
