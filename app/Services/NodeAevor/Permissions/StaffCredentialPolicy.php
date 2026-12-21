<?php

namespace Pterodactyl\Services\NodeAevor\Permissions;

final class StaffCredentialPolicy
{
    public const PREFIX = 'na_staff_';
    public const MAX_MINUTES = 1440;

    public static function normalizeIp(?string $ip): ?string
    {
        if ($ip === null || $ip === '') { return null; }
        if (!filter_var($ip,FILTER_VALIDATE_IP)) { throw new \InvalidArgumentException('Use one literal IPv4 or IPv6 address.'); }
        return inet_ntop(inet_pton($ip));
    }

    public static function validToken(?string $secret): bool
    {
        return is_string($secret) && preg_match('/\Ana_staff_[a-f0-9]{64}\z/', $secret) === 1;
    }

    public static function usable(object $row, int $server, int $now, string $stamp, string $head, ?string $ip): bool
    {
        if ((int)$row->server_id !== $server || $row->revoked_at !== null || (int)$row->created_at > $now
            || (int)$row->expires_at <= $now || !hash_equals($row->credential_stamp,$stamp) || !hash_equals($row->role_head,$head)) { return false; }
        if ($row->allowed_ip === null) { return true; }
        try { return $ip !== null && hash_equals($row->allowed_ip,self::normalizeIp($ip) ?? ''); }
        catch (\InvalidArgumentException $e) { return false; }
    }
}
