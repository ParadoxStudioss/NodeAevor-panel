<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Exceptions\DisplayException;

final class NodeCapacity
{
    /** Caller holds destination node lock; only applies to the explicitly enabled bounded mode. */
    public static function check(Node $node,int $memory,int $disk,?int $exclude=null):void
    {
        if(!config('nodeaevor.stage10.correlated_transfer'))return;
        $bound=Server::query()->where('node_id',$node->id);
        if($exclude!==null)$bound->where('id','!=',$exclude);
        $rows=$bound->sharedLock()->get(['memory','disk'])->concat(Server::query()->join('server_transfers as t','t.server_id','=','servers.id')->where('t.new_node',$node->id)->whereNull('t.successful')->sharedLock()->get(['servers.memory','servers.disk']));
        if($node->maintenance_mode||$rows->contains(fn($s)=>$s->memory<=0||$s->disk<=0)||!TransferPolicy::capacity($node->memory,(int)$node->memory_overallocate,(int)$rows->sum('memory'),$memory)||!TransferPolicy::capacity($node->disk,(int)$node->disk_overallocate,(int)$rows->sum('disk'),$disk))throw new DisplayException('Node capacity is not available in bounded infrastructure mode.');
    }
}
