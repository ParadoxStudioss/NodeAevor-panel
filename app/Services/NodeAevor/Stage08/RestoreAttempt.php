<?php

declare(strict_types=1);

namespace Pterodactyl\Services\NodeAevor\Stage08;

/** Callback identity is independent from the backup identifier; retries of old callbacks cannot release a newer restore. */
final class RestoreAttempt
{
    public static function matches(object $attempt, int $backup, mixed $token): bool
    {
        return in_array($attempt->state, ['pending', 'uncertain'], true)
            && (int) $attempt->backup_id === $backup
            && is_string($token) && preg_match('/\A[a-f0-9-]{36}\z/D', $token) === 1
            && hash_equals($attempt->attempt, $token);
    }
}
