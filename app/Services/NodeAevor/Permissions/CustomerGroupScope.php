<?php
namespace Pterodactyl\Services\NodeAevor\Permissions;

use Illuminate\Support\Facades\DB;

/** A server belongs to its current owner's explicit customer group, not an infrastructure server group. */
final class CustomerGroupScope
{
    public static function enabled(): bool { return (bool) config('nodeaevor.roles.customer_groups', false); }
    public static function forUser(int $id): ?int {
        if (!self::enabled()) return null;
        $group = DB::table('nodeaevor_customer_group_members')->where('user_id',$id)->value('group_id');
        return $group === null ? null : (int)$group;
    }
    public static function trustedTarget(string $action, array $target): array {
        $spec = PermissionCatalog::actions()[$action] ?? null;
        if (!$spec || !in_array('customer_group_id', $spec['scope'], true)) return $target;
        // Never allow a caller-provided group to replace the authoritative current membership.
        if (isset($target['server_id']) || isset($target['user_id'])) {
            unset($target['customer_group_id']);
            if (!self::enabled()) return $target;
            $user = isset($target['server_id']) ? DB::table('servers')->where('id',$target['server_id'])->value('owner_id') : $target['user_id'];
            $group = $user === null ? null : self::forUser((int)$user);
            if ($group !== null) $target['customer_group_id'] = $group;
        } elseif (!self::enabled()) {
            unset($target['customer_group_id']);
        }
        return $target;
    }
}
