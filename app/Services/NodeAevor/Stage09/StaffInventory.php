<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

final class StaffInventory
{
    public const STATES=['installed','installing','install_failed','reinstall_failed','suspended','restoring_backup'];
    /** Convert trusted server-read grants to OR clauses; each clause intersects every scope dimension. */
    public static function clauses(array $grants, int $now, bool $groups = false): array
    {
        $result=[];
        foreach ($grants as $grant) {
            if (($grant['action']??null)!=='servers.read' || (($grant['expires_at']??null)!==null && $grant['expires_at'] <= $now)) continue;
            $scope=$grant['scope']??null;
            if ($scope === ['global'=>true]) return [['global'=>true]];
            if (!is_array($scope) || !$scope || array_diff(array_keys($scope),$groups?['server_id','node_id','location_id','customer_group_id']:['server_id','node_id','location_id'])) continue;
            foreach ($scope as $id) if (!is_int($id) || $id<1) continue 2;
            $result[]=$scope;
        }
        return $result;
    }
}
