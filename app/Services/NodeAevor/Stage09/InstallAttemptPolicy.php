<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

final class InstallAttemptPolicy
{
    public static function matches(object $row, int $node, ?string $attempt, bool $reinstall, ?string $status): bool
    {
        return $attempt !== null && preg_match('/\A[a-f0-9]{32}\z/', $attempt) === 1
            && hash_equals($row->attempt, $attempt) && (int)$row->node_id === $node
            && (bool)$row->reinstall === $reinstall && $row->state === 'reserved' && $status === 'installing';
    }
}
