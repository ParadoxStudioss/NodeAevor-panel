<?php

namespace Pterodactyl\Services\NodeAevor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;

/** Local-operator ownership control. Never expose these methods through HTTP. */
final class OwnershipService
{
    public const TTL_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;

    public function locked(callable $callback): mixed
    {
        return DB::transaction(function () use ($callback) {
            $state = DB::table('nodeaevor_ownership')->where('id', 1)->lockForUpdate()->first();
            if (!$state) {
                throw new DisplayException('Ownership state missing; contact the local operator.');
            }
            return $callback($state);
        });
    }

    private function localOnly(): void
    {
        if (!app()->runningInConsole()) {
            throw new DisplayException('This operation requires local operator authority.');
        }
    }

    private function emptyInstallation(): bool
    {
        foreach (['users', 'servers', 'nodes', 'activity_logs', 'api_keys'] as $table) {
            if (DB::table($table)->exists()) {
                return false;
            }
        }
        return true;
    }

    private function validClaim(object $state): bool
    {
        return $state->state === 'claim_pending' && $state->claim_hash !== null
            && $state->claim_expires_at !== null && $state->claim_attempts < self::MAX_ATTEMPTS
            && CarbonImmutable::parse($state->claim_expires_at)->isFuture();
    }

    public function issueFreshClaim(bool $operatorAttestsFresh): string
    {
        $this->localOnly();
        return $this->locked(function ($state) use ($operatorAttestsFresh) {
            if (!$operatorAttestsFresh || $state->owner_id !== null || !in_array($state->state, ['unclaimed', 'claim_pending'], true)
                || !$this->emptyInstallation() || $this->validClaim($state)) {
                throw new DisplayException('Fresh setup is unavailable. Use the existing-administrator procedure where applicable.');
            }
            $token = bin2hex(random_bytes(32));
            DB::table('nodeaevor_ownership')->where('id', 1)->update([
                'state' => 'claim_pending', 'claim_hash' => hash('sha256', $token),
                'claim_expires_at' => CarbonImmutable::now()->addMinutes(self::TTL_MINUTES), 'claim_attempts' => 0,
            ]);
            return $token;
        });
    }

    public function claim(string $token, array $identity, string $password): User
    {
        $this->localOnly();
        // Commit failed-attempt counters rather than throwing from inside the transaction.
        $result = $this->locked(function ($state) use ($token, $identity, $password) {
            if (!$this->validClaim($state) || $state->owner_id !== null || !$this->emptyInstallation()) {
                return null;
            }
            if (strlen($token) !== 64 || !hash_equals($state->claim_hash, hash('sha256', $token))) {
                DB::table('nodeaevor_ownership')->where('id', 1)->increment('claim_attempts');
                return null;
            }
            AccountPolicy::assertNewPassword($password, true);
            $user = new User();
            $user->forceFill([
                'uuid' => (string) Str::uuid(), 'email' => $identity['email'] ?? '',
                'username' => $identity['username'] ?? '', 'name_first' => $identity['name_first'] ?? '',
                'name_last' => $identity['name_last'] ?? '', 'password' => Hash::make($password),
                'root_admin' => true,
            ])->saveOrFail();
            $this->assign($state, $user, 'fresh_claim');
            return $user;
        });
        if (!$result) {
            throw new DisplayException('Owner claim refused. Check local setup status and authorization.');
        }
        return $result;
    }

    public function selectExisting(int $id, bool $confirmed): void
    {
        $this->localOnly();
        $this->locked(function ($state) use ($id, $confirmed) {
            if (!$confirmed || $state->owner_id !== null || $this->validClaim($state)) {
                throw new DisplayException('Existing Owner selection refused.');
            }
            $user = User::query()->lockForUpdate()->findOrFail($id);
            if (!$user->root_admin) {
                throw new DisplayException('Only an existing authorized administrator can be selected.');
            }
            $this->assign($state, $user, 'legacy_select');
        });
    }

    public function transfer(int $expectedOwner, int $nextOwner, bool $confirmed): void
    {
        $this->localOnly();
        $this->locked(function ($state) use ($expectedOwner, $nextOwner, $confirmed) {
            if (!$confirmed || $state->state !== 'claimed' || (int) $state->owner_id !== $expectedOwner || $expectedOwner === $nextOwner) {
                throw new DisplayException('Owner transfer refused; stale or unconfirmed operation.');
            }
            $user = User::query()->lockForUpdate()->findOrFail($nextOwner);
            if (!$user->root_admin) {
                throw new DisplayException('Transfer requires an existing administrator.');
            }
            $this->assign($state, $user, 'local_transfer');
        });
    }

    /** Break-glass recovery is an explicit interactive local operation, never an HTTP endpoint. */
    public function recover(int $expectedOwner, int $expectedRevision, string $password, bool $confirmed): User
    {
        $this->localOnly();
        AccountPolicy::assertNewPassword($password, true);
        $user = $this->locked(function ($state) use ($expectedOwner, $expectedRevision, $password, $confirmed) {
            if (!$confirmed || $state->state !== 'claimed' || (int) $state->owner_id !== $expectedOwner
                || (int) $state->revision !== $expectedRevision) {
                throw new DisplayException('Recovery refused; stale or unconfirmed operation.');
            }
            $user = User::query()->lockForUpdate()->findOrFail($expectedOwner);
            if (!$user->root_admin) {
                throw new DisplayException('Owner state inconsistent; restore a verified backup before recovery.');
            }
            if (password_verify($password, $user->password)) {
                throw new DisplayException('Recovery requires a different password.');
            }
            $user->forceFill([
                'password' => Hash::make($password), 'remember_token' => Str::random(60),
                'use_totp' => false, 'totp_secret' => null, 'totp_authenticated_at' => null,
            ])->saveOrFail();
            $user->recoveryTokens()->delete();
            DB::table('password_resets')->where('email', $user->email)->delete();
            // Deliberate emergency invalidation, limited to the designated Owner account.
            DB::table('api_keys')->where('user_id', $user->id)->delete();
            foreach (['nodeaevor_sessions' => 'account.session.revoked', 'nodeaevor_staff_credentials' => 'account.credential.revoked', 'nodeaevor_trusted_devices' => 'account.device.revoked'] as $table => $kind) {
                $rows = DB::table($table)->where('user_id', $user->id)->whereNull('revoked_at')->lockForUpdate()->get(['id']);
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update(['revoked_at' => time()]);
                    SecurityEventLog::append($user->id, $kind, $row->id);
                }
            }
            foreach ($user->passkeys()->lockForUpdate()->get() as $key) {
                SecurityEventLog::append($user->id, 'account.passkey.revoked', $key->id);
                $key->delete();
            }
            foreach (DB::table('nodeaevor_external_identities')->where('user_id',$user->id)->lockForUpdate()->get() as $identity) {
                SecurityEventLog::append($user->id,'account.identity.revoked',$identity->id);
                DB::table('nodeaevor_external_identities')->where('id',$identity->id)->delete();
            }
            DB::table('nodeaevor_identity_challenges')->where('user_id', $user->id)->delete();
            $this->assign($state, $user, 'local_recovery');
            return $user;
        });
        // Existing revocation listener queues node-wide connection invalidation. The
        // database recovery is committed; daemon delivery remains separately observable.
        \Pterodactyl\Events\User\PasswordChanged::dispatch($user);
        return $user;
    }

    private function assign(object $state, User $user, string $action): void
    {
        $revision = $state->revision + 1;
        DB::table('nodeaevor_ownership')->where('id', 1)->update([
            'state' => 'claimed', 'owner_id' => $user->id, 'claim_hash' => null,
            'claim_expires_at' => null, 'claim_attempts' => 0, 'revision' => $revision,
        ]);
        DB::table('nodeaevor_owner_events')->insert([
            'action' => $action, 'previous_owner_id' => $state->owner_id, 'owner_id' => $user->id,
            'revision' => $revision, 'created_at' => CarbonImmutable::now(),
        ]);
    }

    /** Serialize legacy account creation with fresh setup; never grant ownership here. */
    public function beforeLegacyCreation(object $state): void
    {
        if ($this->validClaim($state)) {
            throw new DisplayException('Local owner setup is pending. Finish setup or allow the claim to expire.');
        }
        if ($state->owner_id === null) {
            DB::table('nodeaevor_ownership')->where('id', 1)->update([
                'state' => 'legacy', 'claim_hash' => null, 'claim_expires_at' => null, 'claim_attempts' => 0,
            ]);
        }
    }

    public function protectOwner(object $state, int $userId): void
    {
        if ($state->owner_id !== null && (int) $state->owner_id === $userId) {
            throw new DisplayException('The designated Owner is protected. Use the local ownership procedure.');
        }
    }
}
