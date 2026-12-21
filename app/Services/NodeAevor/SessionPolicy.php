<?php

namespace Pterodactyl\Services\NodeAevor;

final class SessionPolicy
{
    public const ABSOLUTE_SECONDS = 604800;
    public const STEP_UP_SECONDS = 600;

    public static function active(object $row, int $userId, string $stamp, int $now, int $idleSeconds): bool
    {
        return (int) $row->user_id === $userId && $row->revoked_at === null
            && (int) $row->authenticated_at <= $now && (int) $row->last_seen_at <= $now
            && (int) $row->last_seen_at >= (int) $row->authenticated_at
            && (int) $row->expires_at > $now && (int) $row->last_seen_at + $idleSeconds > $now
            && hash_equals($row->credential_stamp, $stamp);
    }

    public static function recent(object $row, int $now): bool
    {
        return (int) $row->authenticated_at <= $now && (int) $row->authenticated_at + self::STEP_UP_SECONDS > $now;
    }
}
