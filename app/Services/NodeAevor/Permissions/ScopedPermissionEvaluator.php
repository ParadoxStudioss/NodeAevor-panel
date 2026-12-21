<?php

namespace Pterodactyl\Services\NodeAevor\Permissions;

/**
 * Pure authorization prototype, not an HTTP permission boundary yet.
 * Owner identity, membership, target ancestry, time and grant records MUST be
 * resolved by a trusted server-side adapter (never from request JSON).
 */
final class ScopedPermissionEvaluator
{
    private const IDS = ['location_id','node_id','server_id','customer_group_id','user_id'];

    public function decide(bool $owner, array $grants, string $action, array $target, int $now): array
    {
        $spec = PermissionCatalog::actions()[$action] ?? null;
        if (!$spec) { return $this->result(false, 'unknown_action'); }
        if (!$this->validTarget($spec, $target)) { return $this->result(false, 'invalid_target'); }
        if ($owner) { return $this->result(true, 'designated_owner'); }
        if ($spec['owner_only']) { return $this->result(false, 'owner_required'); }
        foreach ($grants as $grant) {
            if (!$this->validGrant($grant)) { return $this->result(false, 'invalid_grant_set'); }
        }
        foreach ($grants as $grant) {
            if ($grant['action'] === $action && $this->active($grant, $now) && $this->matches($grant['scope'], $target)) {
                return $this->result(true, 'matching_grant');
            }
        }
        return $this->result(false, 'no_matching_grant');
    }

    /** Every requested grant must fit inside one live delegable authority grant. */
    public function canDelegate(bool $owner, array $authority, array $requested, int $now): bool
    {
        if ($requested === [] || !$this->decide($owner, $authority, 'roles.assign', [], $now)['allowed']) { return false; }
        foreach ($requested as $grant) {
            if (!$this->validGrant($grant) || !$this->active($grant, $now)) { return false; }
            if (PermissionCatalog::actions()[$grant['action']]['owner_only']) { return false; }
            if ($owner) { continue; }
            $covered = false;
            foreach ($authority as $held) {
                if ($held['action'] !== $grant['action'] || !$held['delegable'] || !$this->active($held, $now)) { continue; }
                if ($held['expires_at'] !== null && ($grant['expires_at'] === null || $grant['expires_at'] > $held['expires_at'])) { continue; }
                if ($this->covers($held['scope'], $grant['scope'])) { $covered = true; break; }
            }
            if (!$covered) { return false; }
        }
        return true;
    }

    public function validGrant(mixed $grant): bool
    {
        if (!is_array($grant) || count($grant) !== 4 || array_diff(array_keys($grant), ['action','scope','expires_at','delegable']) !== []) { return false; }
        if (!is_string($grant['action'] ?? null) || !is_array($grant['scope'] ?? null) || !is_bool($grant['delegable'] ?? null)
            || !array_key_exists('expires_at', $grant) || ($grant['expires_at'] !== null && (!is_int($grant['expires_at']) || $grant['expires_at'] < 1))) { return false; }
        $spec = PermissionCatalog::actions()[$grant['action']] ?? null;
        if (!$spec || $spec['owner_only']) { return false; }
        $scope = $grant['scope'];
        if ($scope === ['global' => true]) {
            // File capabilities always require explicit server/path confinement for staff.
            return !in_array('path_prefix', $spec['scope'], true);
        }
        if (!$scope || array_diff(array_keys($scope), $spec['scope']) !== []) { return false; }
        foreach ($scope as $key => $value) {
            if ($key === 'path_prefix') {
                if (!$this->canonicalPath($value)) { return false; }
            } elseif (!is_int($value) || $value < 1) { return false; }
        }
        if (in_array('path_prefix', $spec['scope'], true) && (!isset($scope['server_id']) || !isset($scope['path_prefix']))) { return false; }
        return true;
    }

    private function validTarget(array $spec, array $target): bool
    {
        $keys = array_unique(array_merge($spec['required'], array_diff($spec['scope'], ['path_prefix'])));
        if (array_diff(array_keys($target), $keys) !== []) { return false; }
        foreach ($spec['required'] as $required) { if (!array_key_exists($required, $target)) { return false; } }
        foreach ($target as $key => $value) {
            if ($key === 'path') { if (!$this->canonicalPath($value)) { return false; } }
            elseif (!in_array($key, self::IDS, true) || !is_int($value) || $value < 1) { return false; }
        }
        return true;
    }

    private function active(array $grant, int $now): bool { return $grant['expires_at'] === null || $grant['expires_at'] > $now; }

    private function matches(array $scope, array $target): bool
    {
        if ($scope === ['global' => true]) { return true; }
        foreach ($scope as $key => $value) {
            if ($key === 'path_prefix') {
                if (!isset($target['path']) || !$this->under($value, $target['path'])) { return false; }
            } elseif (!array_key_exists($key, $target) || $target[$key] !== $value) { return false; }
        }
        return true;
    }

    private function covers(array $held, array $requested): bool
    {
        if ($held === ['global' => true]) { return true; }
        if ($requested === ['global' => true]) { return false; }
        foreach ($held as $key => $value) {
            if (!array_key_exists($key, $requested)) { return false; }
            if ($key === 'path_prefix') { if (!$this->under($value, $requested[$key])) { return false; } }
            elseif ($requested[$key] !== $value) { return false; }
        }
        return true;
    }

    private function canonicalPath(mixed $value): bool
    {
        if (!is_string($value) || strlen($value) > 4096 || $value === '' || $value[0] !== '/' || preg_match('/[\\x00-\\x1f\\x7f%\\\\\\\\]/', $value)) { return false; }
        if ($value === '/') { return true; }
        if (str_ends_with($value, '/')) { return false; }
        foreach (explode('/', substr($value, 1)) as $part) { if ($part === '' || $part === '.' || $part === '..') { return false; } }
        return true;
    }

    private function under(string $prefix, string $path): bool { return $prefix === '/' || $path === $prefix || str_starts_with($path, $prefix . '/'); }
    private function result(bool $allowed, string $reason): array { return ['allowed' => $allowed, 'reason' => $reason]; }
}
