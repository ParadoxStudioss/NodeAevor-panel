<?php

namespace Pterodactyl\Services\NodeAevor\Permissions;

final class RoleDefinition
{
    public static function normalize(string $name, string $description, string $color, array $grants, bool $customerGroups = false): array
    {
        if (preg_match('/[\x00-\x1f\x7f]/', $name . $description)) { throw new \InvalidArgumentException('Invalid role definition.'); }
        $name = trim($name); $description = trim($description);
        if (!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9 ._-]{0,79}\z/', $name)
            || strtolower($name) === 'owner' || strlen($description) > 240
            || preg_match('/[\x00-\x1f\x7f]/', $description) || !preg_match('/\A#[0-9a-fA-F]{6}\z/', $color)
            || !array_is_list($grants) || count($grants) > 128) {
            throw new \InvalidArgumentException('Invalid role definition.');
        }
        $policy = new ScopedPermissionEvaluator();
        $normalized = [];
        foreach ($grants as $grant) {
            if (!$policy->validGrant($grant) || (!$customerGroups && isset($grant['scope']['customer_group_id']))) {
                throw new \InvalidArgumentException('Invalid or unsupported role scope.');
            }
            // Group IDs are accepted only in the explicitly enabled mode; the storage adapter verifies existence.
            ksort($grant['scope']);
            $item = ['action'=>$grant['action'], 'scope'=>$grant['scope'], 'expires_at'=>$grant['expires_at'], 'delegable'=>$grant['delegable']];
            $key = json_encode($item, JSON_THROW_ON_ERROR);
            if (isset($normalized[$key])) { throw new \InvalidArgumentException('Duplicate grant.'); }
            $normalized[$key] = $item;
        }
        ksort($normalized);
        return ['name'=>$name, 'description'=>$description, 'color'=>strtoupper($color), 'grants'=>array_values($normalized)];
    }
}
