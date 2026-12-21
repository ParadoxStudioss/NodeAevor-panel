<?php

namespace Pterodactyl\Services\NodeAevor\Permissions;

final class RoleAudit
{
    public static function digest(array $record, string $key): string
    {
        if ($key === '') { throw new \LogicException('Audit key is unavailable.'); }
        return hash_hmac('sha256', json_encode([
            (int) $record['actor_id'], (int) $record['role_id'], $record['action'], (int) $record['occurred_at'],
            $record['correlation_id'], $record['payload'], $record['previous_digest'],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $key);
    }
}
