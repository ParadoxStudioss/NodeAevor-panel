<?php

namespace Pterodactyl\Services\NodeAevor\Permissions;

final class StaffCredentialPolicy
{
    public const PREFIX = 'na_staff_';
    public const MCP_PREFIX = 'na_mcp_';
    public const MAX_MINUTES = 1440;

    public static function normalizeIp(?string $ip): ?string
    {
        if ($ip === null || $ip === '') { return null; }
        if (!filter_var($ip,FILTER_VALIDATE_IP)) { throw new \InvalidArgumentException('Use one literal IPv4 or IPv6 address.'); }
        return inet_ntop(inet_pton($ip));
    }

    public static function prefix(string $audience): string
    {
        return match($audience) {'staff'=>self::PREFIX, 'mcp'=>self::MCP_PREFIX, default=>throw new \InvalidArgumentException('Invalid audience.')};
    }

    public static function validToken(?string $secret, string $audience = 'staff'): bool
    {
        return in_array($audience,['staff','mcp'],true) && is_string($secret)
            && preg_match('/\A'.self::prefix($audience).'[a-f0-9]{64}\z/', $secret) === 1;
    }

    public static function binding(object $target): string
    {
        return hash('sha256',implode(':',[(int)$target->id,(string)$target->uuid,(int)$target->owner_id,(int)$target->node_id,(int)$target->location_id]));
    }

    public static function powerAction(mixed $action): bool
    {
        return is_string($action) && in_array($action,['start','stop','restart'],true);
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
