<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

final class ProvisioningPolicy
{
    public static function allocationIds(mixed $primary, mixed $extra): array
    {
        if (!is_array($extra) || count($extra) > 1024) throw new \InvalidArgumentException('Invalid additional allocations.');
        $ids = [];
        foreach (array_merge([$primary], $extra) as $id) {
            if (!(is_int($id) || (is_string($id) && preg_match('/\A[1-9][0-9]{0,9}\z/', $id))) || (int)$id < 1 || (int)$id > 4294967295) throw new \InvalidArgumentException('Invalid allocation identity.');
            $ids[(int)$id] = (int)$id;
        }
        sort($ids, SORT_NUMERIC);
        return array_values($ids);
    }

    public static function allocationsAvailable(array $ids, iterable $rows, int $node): bool
    {
        $seen = [];
        foreach ($rows as $row) {
            if ((int)$row->node_id !== $node || $row->server_id !== null || !in_array((int)$row->id, $ids, true) || isset($seen[$row->id])) return false;
            $seen[$row->id] = true;
        }
        return count($seen) === count($ids);
    }

    public static function image(string $value): bool
    {
        // Syntax-only validation; registry trust is the operator's responsibility.
        if (strlen($value) > 255 || !preg_match('~\A[a-zA-Z0-9][a-zA-Z0-9._:/-]*(?:@sha256:[a-f0-9]{64})?\z~D', $value)) return false;
        return !str_contains($value, '..') && !str_contains($value, '//') && !str_contains($value, '://') && !str_ends_with($value, '/') && !str_ends_with($value, ':');
    }
}
