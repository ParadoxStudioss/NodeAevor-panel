<?php

namespace Pterodactyl\Services\Servers;

use Pterodactyl\Models\Server;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;

class ReinstallServerService
{
    /**
     * ReinstallService constructor.
     */
    public function __construct(
        private ConnectionInterface $connection,
        private DaemonServerRepository $daemonServerRepository,
    ) {
    }

    /**
     * Reinstall a server on the remote daemon.
     *
     * @throws \Throwable
     * @throws DisplayException
     */
    public function handle(Server $server): Server
    {
        if (!$server->canBeReinstalled()) {
            throw new DisplayException(trans('admin/server.exceptions.skipping_install_script'));
        }

        $history = \Pterodactyl\Services\NodeAevor\Stage09\LifecycleHistory::enabled();
        $attempt = null;
        $durable = $history || \Pterodactyl\Services\NodeAevor\Stage09\InstallAttempts::enabled();
        $server = $this->connection->transaction(function () use ($server, $durable, &$attempt) {
            $server = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            if ($server->transfer()->exists()) throw new DisplayException('Reinstallation is blocked during a transfer.');
            if (!$server->canBeReinstalled() || in_array($server->status, [Server::STATUS_INSTALLING, Server::STATUS_RESTORING_BACKUP, Server::STATUS_SUSPENDED], true)) {
                throw new DisplayException('Server is not available for reinstall.');
            }
            if (config('nodeaevor.stage08.reinstall_backup_required')) {
                app(\Pterodactyl\Services\NodeAevor\Stage08\ReinstallBackupGuard::class)->assertFresh($server);
            }
            \Pterodactyl\Services\NodeAevor\Stage09\EggApproval::assertApproved($server->egg,$server->image);
            $before = $server->status;
            $server->fill(['status' => Server::STATUS_INSTALLING])->save();
            \Pterodactyl\Services\NodeAevor\Stage09\LifecycleHistory::record($server, 'reinstall_reserved', $before, $server->status);
            $attempt = \Pterodactyl\Services\NodeAevor\Stage09\InstallAttempts::reserve($server,true);
            if (!$durable) $this->daemonServerRepository->setServer($server)->reinstall();

            return $server->refresh();
        });
        if ($durable) {
            // Commit the reservation before contacting Wings; an uncertain result must not release it.
            try { $this->daemonServerRepository->setServer($server)->reinstall($attempt); }
            catch (\Throwable $e) {
                \Pterodactyl\Services\NodeAevor\Stage09\LifecycleHistory::record($server, 'dispatch_uncertain', Server::STATUS_INSTALLING, $server->refresh()->status);
                throw new DisplayException('Reinstall outcome uncertain. Verify Wings state before retrying.');
            }
            \Pterodactyl\Services\NodeAevor\Stage09\LifecycleHistory::record($server, 'dispatch_acknowledged', Server::STATUS_INSTALLING, $server->refresh()->status);
        }
        return $server->refresh();
    }
}
