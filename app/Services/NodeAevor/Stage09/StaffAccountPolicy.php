<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

/** A review binds the account's role set and lifecycle state, not credential material. */
final class StaffAccountPolicy
{
    public static function review(int $id, bool $root, bool $mfa, iterable $memberships): string
    {
        $roles = [];
        foreach ($memberships as $member) {
            $roles[] = [(int)$member->role_id, (int)$member->revision, $member->expires_at === null ? null : (int)$member->expires_at];
        }
        usort($roles, fn($a,$b) => $a[0] <=> $b[0]);
        return TemplateManifest::digest(['id'=>$id,'root'=>$root,'mfa'=>$mfa,'roles'=>$roles]);
    }
    public static function eligible(int $actor, int $target, bool $root, string $review, string $actual): bool
    {
        return $actor > 0 && $target > 0 && $actor !== $target && !$root && preg_match('/\A[a-f0-9]{64}\z/', $review) === 1 && hash_equals($actual,$review);
    }
}
