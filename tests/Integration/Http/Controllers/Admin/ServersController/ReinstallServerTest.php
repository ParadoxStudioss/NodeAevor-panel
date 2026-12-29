<?php

namespace Pterodactyl\Tests\Integration\Http\Controllers\Admin\ServersController;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Tests\Integration\Http\HttpTestCase;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;

class ReinstallServerTest extends HttpTestCase
{
    public function testUnconfirmedReinstallDoesNotReachWings(): void
    {
        $server = $this->createServerModel();
        $this->mock(DaemonServerRepository::class)->shouldNotReceive('setServer');

        $this->actingAs(User::factory()->admin()->create())
            ->postJson(route('admin.servers.view.manage.reinstall', ['server' => $server]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.meta.source_field', 'reviewed_reinstall');

        $this->assertNull($server->refresh()->status);
    }

    /**
     * Test that a server can be reinstalled from the admin area.
     */
    public function testServerCanBeReinstalled(): void
    {
        $server = $this->createServerModel();

        $service = \Mockery::mock(DaemonServerRepository::class);
        $this->app->instance(DaemonServerRepository::class, $service);

        $service->expects('setServer')
            ->with(\Mockery::on(fn ($value) => $value->uuid === $server->uuid))
            ->andReturnSelf()
            ->getMock()
            ->expects('reinstall')
            ->andReturnUndefined();

        $this->actingAs(User::factory()->admin()->create())
            ->withHeaders(['Accept' => 'text/html'])
            ->post(route('admin.servers.view.manage.reinstall', ['server' => $server]), ['reviewed_reinstall' => true])
            ->assertRedirect();

        $this->assertSame(Server::STATUS_INSTALLING, $server->refresh()->status);
    }

    /**
     * Test that a server configured to skip its egg's install script cannot be reinstalled from
     * the admin area.
     */
    public function testServerConfiguredToSkipScriptsCannotBeReinstalled(): void
    {
        $server = $this->createServerModel(['skip_scripts' => true]);

        $service = \Mockery::mock(DaemonServerRepository::class);
        $this->app->instance(DaemonServerRepository::class, $service);

        $service->expects('setServer')->never();

        $this->actingAs(User::factory()->admin()->create())
            ->withHeaders(['Accept' => 'text/html'])
            ->post(route('admin.servers.view.manage.reinstall', ['server' => $server]), ['reviewed_reinstall' => true])
            ->assertRedirect();

        $this->assertNull($server->refresh()->status);
    }
}
