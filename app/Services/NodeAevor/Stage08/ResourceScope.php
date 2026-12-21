<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage08;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** Optional restrictive resource allowlists. Missing kinds preserve stock access; [] denies the entire kind. */
final class ResourceScope
{
    public const RELATIONS = ['database'=>'databases','backup'=>'backups','allocation'=>'allocations','schedule'=>'schedules'];

    public static function normalize(array $input): array
    {
        $result = [];
        foreach ($input as $kind => $ids) {
            if (!isset(self::RELATIONS[$kind]) || !is_array($ids) || !array_is_list($ids) || count($ids)>200) {
                throw new \InvalidArgumentException('Invalid resource scope.');
            }
            foreach ($ids as $id) {
                if (!is_int($id) || $id<1 || $id>4294967295) { throw new \InvalidArgumentException('Invalid resource ID.'); }
            }
            $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);$result[$kind]=$ids;
        }
        ksort($result);return $result;
    }

    public static function allows(array $scope,string $kind,int $id): bool
    {
        return !array_key_exists($kind,$scope) || in_array($id,$scope[$kind],true);
    }

    /** Read current membership on every use. A removed member must not inherit unrestricted access. */
    public static function forActor(User $user, Server $server): array
    {
        if ($user->root_admin || $user->id===$server->owner_id) { return []; }
        $member=$server->subusers()->where('user_id',$user->id)->first();
        if (!$member) { return array_fill_keys(array_keys(self::RELATIONS),[]); }
        return self::normalize($member->resource_scope ?? []);
    }

    public static function require(User $user,Server $server,string $kind,int $id): void
    {
        abort_unless(self::allows(self::forActor($user,$server),$kind,$id),404);
    }

    public static function query(User $user,Server $server,string $kind): mixed
    {
        $relation=self::RELATIONS[$kind];$query=$server->{$relation}();$scope=self::forActor($user,$server);
        return array_key_exists($kind,$scope)?$query->whereIn($query->getRelated()->getQualifiedKeyName(),$scope[$kind]):$query;
    }

    /** A restricted actor cannot create unscoped resources, delegate around their scope, or edit server-wide automation. */
    public static function permitsAbility(array $scope,string $ability): bool
    {
        if (!$scope) { return true; }
        if (in_array($ability,['activity.read','user.create','user.update','user.delete','schedule.create','schedule.update','schedule.delete','workflow.registered','workflow.cross-server'],true)) { return false; }
        foreach (array_keys($scope) as $kind) {
            if ($ability===$kind.'.create') { return false; }
        }
        return true;
    }
}
