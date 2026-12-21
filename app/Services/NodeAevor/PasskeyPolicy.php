<?php

namespace Pterodactyl\Services\NodeAevor;

use Illuminate\Http\Request;
use Pterodactyl\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class PasskeyPolicy
{
    public static function enabled(Request $request): bool
    {
        return (bool) config('nodeaevor.account.passkeys', false) && IdentityChallenges::secure($request);
    }

    public static function requireEnabled(Request $request): void
    {
        if (!self::enabled($request)) { throw new AccessDeniedHttpException('Passkeys unavailable.'); }
        // Canonical configured origin only; never derive trust from arbitrary Host headers.
        $origin=IdentityChallenges::origin();
        config(['passkeys.relying_party_id'=>parse_url($origin,PHP_URL_HOST),'passkeys.allowed_origins'=>[$origin],'passkeys.timeout'=>60000]);
    }

    public static function eligible(User $user, object $key): bool
    {
        return $user->use_totp && (int) $key->user_id === $user->id
            && hash_equals((string)$key->credential_stamp,LoginChallenge::stamp($user));
    }
}
