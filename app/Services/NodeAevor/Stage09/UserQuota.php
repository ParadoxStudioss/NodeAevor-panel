<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

use Pterodactyl\Models\User;
use Pterodactyl\Models\Server;
use Pterodactyl\Exceptions\DisplayException;

/** All supported creation, build-change and ownership-transfer increases share the owner row lock. */
final class UserQuota
{
    public static function enabled(): bool { return (bool)config('nodeaevor.stage09.quota_enabled'); }
    public static function lock(array $ids): void
    {
        if(!self::enabled())return;
        $ids=array_values(array_unique(array_map('intval',$ids)));sort($ids,SORT_NUMERIC);
        if(User::query()->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get(['id'])->count()!==count($ids))throw new DisplayException('Quota owner not found.');
    }
    public static function limits(int $owner): array
    {
        $overrides=(array)config('nodeaevor.stage09.user_quotas',[]);
        $limits=$overrides[$owner]??config('nodeaevor.stage09.default_quota',[]);
        if(!is_array($limits))throw new DisplayException('Invalid quota configuration.');
        return $limits;
    }
    public static function check(int $owner,array $candidate,?int $exclude=null): void
    {
        if(!self::enabled())return;
        $limits=self::limits($owner);
        if(!$limits)return;
        $query=Server::query()->where('owner_id',$owner);
        if($exclude!==null)$query->where('id','!=',$exclude);
        $rows=$query->get(['memory','disk','cpu'])->map(fn($row)=>['memory'=>(int)$row->memory,'disk'=>(int)$row->disk,'cpu'=>(int)$row->cpu]);
        try{QuotaPolicy::check($limits,$rows,$candidate);}catch(\InvalidArgumentException $e){throw new DisplayException($e->getMessage());}
    }
}
