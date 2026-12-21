<?php

namespace Pterodactyl\Console\Commands;

use Illuminate\Console\Command;

class UpgradeCommand extends Command
{
    protected $signature = 'p:upgrade
        {--user= : The user that PHP runs under.}
        {--group= : The group that PHP runs under.}
        {--url= : The specific archive to download.}
        {--release= : A specific release version.}
        {--skip-download : If set no archive will be downloaded.}';

    protected $description = 'NodeAevor development safeguard: automatic upgrades are not yet supported.';

    public function handle(): int
    {
        // Never allow the upstream downloader, extraction, shell execution or
        // database seeding to run on an unqualified NodeAevor candidate.
        $this->error('Automatic upgrades are disabled in this NodeAevor development build. No changes were made. See docs/nodeaevor/MIGRATION.md.');

        return self::FAILURE;
    }
}
