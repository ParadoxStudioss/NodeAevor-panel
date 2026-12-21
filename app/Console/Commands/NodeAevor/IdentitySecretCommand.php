<?php

namespace Pterodactyl\Console\Commands\NodeAevor;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;

final class IdentitySecretCommand extends Command
{
    protected $signature='nodeaevor:identity-secret';
    protected $description='Encrypt an optional identity provider secret for the local deployment configuration';

    public function handle(): int
    {
        if (PHP_SAPI!=='cli' || !$this->input->isInteractive()) { $this->error('Interactive local CLI required.'); return self::FAILURE; }
        $secret=$this->secret('Provider client secret');
        if (!is_string($secret)||$secret===''||strlen($secret)>4096||!config('app.key')) { $this->error('Secret or application key unavailable.'); return self::FAILURE; }
        $this->line(Crypt::encryptString($secret));
        $this->warn('Store only this encrypted value in the selected provider configuration. Do not share either value.');
        return self::SUCCESS;
    }
}
