<?php

namespace Pterodactyl\Console\Commands\NodeAevor;

use Illuminate\Console\Command;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\OwnershipService;

final class OwnerCommand extends Command
{
    protected $signature = 'nodeaevor:owner {action : issue, claim, select, transfer, status, or recover}';
    protected $description = 'Manage the designated Owner using local interactive operator authority.';

    public function handle(OwnershipService $owners): int
    {
        if (!$this->input->isInteractive()) {
            $this->error('Interactive local operator required.');
            return self::FAILURE;
        }
        switch ($this->argument('action')) {
            case 'status':
                $state = $owners->locked(fn ($state) => $state);
                $this->table(['State', 'Owner account ID', 'Revision'], [[$state->state, $state->owner_id ?? 'Not selected', $state->revision]]);
                $owner = $state->owner_id ? User::query()->find($state->owner_id) : null;
                if ($owner) {
                    $this->line('Designated Owner: ' . $owner->username);
                    $this->line('Administrator: ' . ($owner->root_admin ? 'yes' : 'no'));
                    $this->line('Two-factor authentication: ' . ($owner->use_totp ? 'enabled' : 'disabled'));
                }
                $this->line('Tracked sessions: ' . (config('nodeaevor.sessions.enabled') ? 'enabled' : 'disabled'));
                $this->line('Secure session cookie: ' . (config('session.secure') === true ? 'enabled' : 'disabled'));
                $this->line('Session idle lifetime (minutes): ' . config('session.lifetime'));
                if (config('nodeaevor.sessions.enabled') && parse_url((string) config('app.url'), PHP_URL_SCHEME) !== 'https') {
                    $this->warn('Set APP_URL to the HTTPS address users open in their browser. Tracked sessions require HTTPS.');
                }
                break;
            case 'recover':
                $current = $this->positiveId($this->ask('Designated Owner numeric ID (see status)'));
                $revision = $this->positiveId($this->ask('Current ownership revision (see status)'));
                $this->warn('Emergency recovery rotates the password, clears MFA and revokes this Owner’s browser sessions, reset tokens and API credentials. Existing integrations may stop. Back up the database first.');
                if (!$this->confirm('I verified local authority, the backup, and the affected integrations. Proceed?', false)) { return self::FAILURE; }
                $password = $this->secret('New password', false);
                if (!is_string($password) || $password !== $this->secret('Repeat new password', false)) { $this->error('Recovery refused.'); return self::FAILURE; }
                $owners->recover($current, $revision, $password, true);
                $this->info('Recovery committed. Re-enroll MFA immediately and verify node revocation delivery.');
                break;
            case 'issue':
                $token = $owners->issueFreshClaim($this->confirm('I have verified this is a fresh, never-used installation with no customer data.'));
                $this->warn('One-time secret (10 minutes). Do not copy to chat, logs, or shell history.');
                $this->line($token);
                break;
            case 'claim':
                $token = $this->secret('One-time secret', false);
                $identity = ['email' => $this->ask('Email'), 'username' => $this->ask('Username'),
                    'name_first' => $this->ask('First name'), 'name_last' => $this->ask('Last name')];
                $password = $this->secret('Password (16–72 bytes)', false);
                $repeat = $this->secret('Repeat password', false);
                if (!is_string($token) || !is_string($password) || $password !== $repeat) {
                    $this->error('Claim refused.');
                    return self::FAILURE;
                }
                $owners->claim($token, $identity, $password);
                $this->info('Owner created. Sign in through the existing login page.');
                break;
            case 'select':
                $id = $this->ask('Existing administrator numeric ID');
                $owners->selectExisting($this->positiveId($id), $this->confirm('Select this existing administrator as the designated Owner?'));
                $this->info('Owner selected. Other administrators retain their existing rights.');
                break;
            case 'transfer':
                $current = $this->positiveId($this->ask('Current Owner numeric ID'));
                $next = $this->positiveId($this->ask('Existing administrator numeric ID for new Owner'));
                $owners->transfer($current, $next, $this->confirm('Transfer designated ownership using local operator authority?'));
                $this->info('Ownership transferred. Review credentials and sessions before further administration.');
                break;
            default:
                $this->error('Unknown ownership action.');
                return self::FAILURE;
        }
        return self::SUCCESS;
    }

    private function positiveId(mixed $value): int
    {
        if (!is_string($value) || !ctype_digit($value) || (int) $value < 1 || strlen($value) > 10) {
            throw new \InvalidArgumentException('A positive numeric account ID is required.');
        }
        return (int) $value;
    }
}
