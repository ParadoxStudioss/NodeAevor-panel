<?php

namespace Pterodactyl\Services\NodeAevor;

/** Bounded deployment configuration. Existing password hashes remain valid. */
final class AccountPolicy
{
    public static function bounded(mixed $value, int $default, int $min, int $max): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A[0-9]{1,6}\z/D', (string) $value)) {
            return $default;
        }
        $value = (int) $value;
        return $value >= $min && $value <= $max ? $value : $default;
    }

    public static function passwordMinimum(bool $owner = false): int
    {
        return max($owner ? 16 : 8, self::bounded(config('nodeaevor.account.password_minimum'), 8, 8, 64));
    }

    public static function validPassword(string $password, int $minimum): bool
    {
        // Bcrypt cannot safely accept more than 72 bytes or embedded NUL.
        return strlen($password) <= 72 && !str_contains($password, "\0")
            && preg_match_all('/./us', $password) >= $minimum;
    }

    public static function passwordRules(bool $owner = false): array
    {
        return ['required', 'string', 'confirmed', 'min:' . self::passwordMinimum($owner), function ($attribute, $value, $fail) use ($owner) {
            if (!is_string($value) || !self::validPassword($value, self::passwordMinimum($owner))) {
                $fail('Use at least ' . self::passwordMinimum($owner) . ' characters and at most 72 UTF-8 bytes, without NUL characters.');
            }
        }];
    }

    public static function assertNewPassword(string $password, bool $owner = false): void
    {
        if (!self::validPassword($password, self::passwordMinimum($owner))) {
            throw new \Pterodactyl\Exceptions\DisplayException('New password does not meet the configured length policy (72-byte maximum).');
        }
    }

    public static function requiresMfa(\Pterodactyl\Models\User $user): bool
    {
        $level = (int) config('pterodactyl.auth.2fa_required', 0);
        if ($level >= 2 || ($level === 1 && $user->root_admin)) { return true; }
        if (!config('nodeaevor.account.staff_mfa')) { return false; }
        if ($user->root_admin) { return true; }
        return \Illuminate\Support\Facades\DB::table('nodeaevor_role_memberships')->where('user_id', $user->id)
            ->where(function ($query) { $query->whereNull('expires_at')->orWhere('expires_at', '>', time()); })->exists();
    }
}
