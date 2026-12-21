<?php

namespace Pterodactyl\Services\NodeAevor;

use Pterodactyl\Models\User;

/** A pending MFA challenge is invalid once the account's credentials change. */
final class LoginChallenge
{
    public static function stamp(User $user): string
    {
        return hash_hmac('sha256', json_encode([
            $user->id, $user->email, $user->password, $user->use_totp, $user->use_totp ? $user->totp_secret : null, $user->root_admin,
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }
}
