<?php

namespace Pterodactyl\Services\NodeAevor\Stage08;

use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\Server;

/** Opt-in safety preflight; does not assert that a backup has been restored or includes excluded files. */
final class ReinstallBackupGuard
{
    public function assertFresh(Server $server, string $operation = 'Reinstall'): void
    {
        $ready = $server->backups()->where('is_successful', true)->where('is_locked', true)
            ->where('completed_at', '>=', now()->subMinutes(30))->where('bytes', '>', 0)
            ->whereNotNull('checksum')->lockForUpdate()->get();
        foreach ($ready as $backup) {
            if (is_string($backup->checksum) && preg_match('/\A(?:sha1:[a-f0-9]{40}|sha256:[a-f0-9]{64})\z/iD', $backup->checksum) && empty($backup->ignored_files)) {
                return;
            }
        }
        throw new DisplayException($operation . ' requires a successful locked backup with a recorded checksum, completed within the last 30 minutes. Create and verify a backup before retrying.');
    }
}
