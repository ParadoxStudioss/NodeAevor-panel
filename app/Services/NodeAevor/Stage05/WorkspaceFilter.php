<?php
namespace Pterodactyl\Services\NodeAevor\Stage05;

/** Exact bounded UUID selection; caller must intersect with the existing authorized server query. */
final class WorkspaceFilter
{
    public static function ids(mixed $value): ?array
    {
        if ($value === null) return null;
        if ($value === 'none') return [];
        if (!is_string($value) || strlen($value)>3700 || $value==='') throw new \InvalidArgumentException('Invalid workspace filter.');
        $ids=explode(',',$value);
        if (count($ids)>100) throw new \InvalidArgumentException('Too many workspace targets.');
        foreach ($ids as $id) if (!preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/',$id)) throw new \InvalidArgumentException('Invalid workspace server ID.');
        return array_values(array_unique($ids));
    }
}
