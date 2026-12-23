<?php

namespace Pterodactyl\Tests\Integration\NodeAevor;

use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

class ManualProvisioningTest extends IntegrationTestCase
{
    public function testManualCreationReservesOnlyAvailablePortsOnTheChosenNode(): void
    {
        $admin = User::factory()->create(['root_admin' => true]);
        $location = Location::factory()->create();
        [$node, $other] = Node::factory()->count(2)->create(['location_id' => $location->id, 'fqdn' => '127.0.0.1'])->all();
        [$primary, $extra] = Allocation::factory()->count(2)->create(['node_id' => $node->id])->all();
        $foreign = Allocation::factory()->create(['node_id' => $other->id]);
        $egg = Egg::query()->where('name', 'Bungeecord')->firstOrFail();
        $route = route('admin.servers.new');
        $data = [
            'name' => 'Manual fixture',
            'owner_id' => $admin->id,
            'node_id' => $node->id,
            'allocation_id' => $primary->id,
            'allocation_additional' => [$extra->id, $foreign->id],
            'nest_id' => $egg->nest_id,
            'egg_id' => $egg->id,
            'image' => 'php:8.3-cli',
            'startup' => 'exec sleep 3600',
            'environment' => ['SERVER_JARFILE' => 'test.jar', 'BUNGEE_VERSION' => '123'],
            'memory' => 128, 'swap' => 0, 'disk' => 512, 'cpu' => 0, 'io' => 500,
            'database_limit' => 0, 'backup_limit' => 0,
            'start_on_completion' => 'on',
            'reviewed_provisioning' => '1',
        ];

        $daemon = \Mockery::mock(DaemonServerRepository::class);
        $daemon->shouldReceive('setServer')->once()->withArgs(fn (Server $server) => $server->node_id === $node->id)->andReturnSelf();
        $daemon->shouldReceive('create')->once()->with(true);
        $this->instance(DaemonServerRepository::class, $daemon);

        config()->set('nodeaevor.sessions.enabled', false);
        $this->actingAs($admin)->withHeader('Accept', 'text/html');
        $this->from($route)->post($route, $data)->assertRedirect($route)->assertSessionHasErrors('allocation_additional.1');
        $this->assertDatabaseHas('allocations', ['id' => $primary->id, 'server_id' => null]);
        $this->assertDatabaseHas('allocations', ['id' => $foreign->id, 'server_id' => null]);

        $this->from($route)->post($route, array_replace($data, ['environment' => 'invalid']))
            ->assertRedirect($route)->assertSessionHasErrors('environment');

        $response = $this->flushSession()->post($route, array_replace($data, ['allocation_additional' => [$extra->id]]));
        $response->assertSessionHasNoErrors();
        $server = Server::query()->where('name', 'Manual fixture')->firstOrFail();
        $response->assertRedirect('/admin/servers/view/' . $server->id);
        $this->assertEqualsCanonicalizing([$primary->id, $extra->id], $server->allocations()->pluck('id')->all());
        $this->assertNotContains($foreign->id, $server->allocations()->pluck('id')->all());
    }
}
