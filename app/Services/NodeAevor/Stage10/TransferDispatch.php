<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;

use Carbon\CarbonImmutable;
use Pterodactyl\Enum\JwtScope;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Services\Nodes\NodeJWTService;
use Pterodactyl\Repositories\Wings\DaemonTransferRepository;

/** Reserve before network dispatch; durable attempt linkage is atomic with a fleet receipt. */
final class TransferDispatch
{
    public function __construct(private ConnectionInterface $connection, private DaemonTransferRepository $daemonTransferRepository, private NodeJWTService $nodeJWTService) {}
    public function start(Server $server, array $validatedData, ?int $actor, ?string $fleetId=null, ?int $expectedSource=null): array
    {
        $node_id=(int)$validatedData['node_id'];$allocation_id=(int)$validatedData['allocation_id'];
        $additional_allocations=array_values(array_diff(array_map('intval',$validatedData['allocation_additional']??[]),[$allocation_id]));
        $ids=\Pterodactyl\Services\NodeAevor\Stage09\ProvisioningPolicy::allocationIds($allocation_id,$additional_allocations);
        $correlated=(bool)config('nodeaevor.stage10.correlated_transfer');
        $transfer=$this->connection->transaction(function()use($server,$node_id,$allocation_id,$additional_allocations,$ids,$actor,$correlated,$fleetId,$expectedSource){
            if($fleetId!==null)app(\Pterodactyl\Services\NodeAevor\Permissions\RoleStore::class)->assertOwner($actor);
            $server=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            $server->validateTransferState();
            if ($expectedSource !== null && $server->node_id !== $expectedSource) throw new \Pterodactyl\Exceptions\DisplayException('Source binding changed after review.');
            if ($fleetId === null && FleetExecution::enabled() && \Illuminate\Support\Facades\DB::table('nodeaevor_fleet_entries')->where('server_id',$server->id)->whereIn('state',['queued','claimed','reserved','uncertain'])->exists()) throw new \Pterodactyl\Exceptions\DisplayException('A fleet operation reserves this server.');
            if ($fleetId !== null) {
                $entry = \Illuminate\Support\Facades\DB::table('nodeaevor_fleet_entries')->where('id',$fleetId)->lockForUpdate()->first();
                if (!$correlated || !$entry || $entry->state !== 'claimed' || (int)$entry->server_id !== $server->id || (int)$entry->source_node !== $expectedSource || (int)$entry->target_node !== $node_id || (int)$entry->memory !== $server->memory || (int)$entry->disk !== $server->disk) throw new \Pterodactyl\Exceptions\DisplayException('Fleet reservation or reviewed resource limits changed.');
                if (json_decode($entry->allocation_ids,true,512,JSON_THROW_ON_ERROR)!==$ids || $server->allocations()->where('node_id',$server->node_id)->count() !== count($ids)) throw new \Pterodactyl\Exceptions\DisplayException('Reviewed source port count changed.');
            }
            if(\Pterodactyl\Services\NodeAevor\Stage09\InstallAttempts::unresolved($server))throw new \Pterodactyl\Exceptions\DisplayException('An installation attempt remains unresolved.');
            if(config('nodeaevor.stage08.workflow_runtime')&&\Illuminate\Support\Facades\DB::table('nodeaevor_workflow_reservations')->where('server_id',$server->id)->exists())throw new \Pterodactyl\Exceptions\DisplayException('A workflow reserves this server.');
            if($correlated && $server->mounts()->exists())throw new \Pterodactyl\Exceptions\DisplayException('Unmount and independently migrate host mounts before correlated transfer.');
            if($server->node_id===$node_id || $server->status!==null)throw new \Pterodactyl\Exceptions\DisplayException('Transfer requires an installed, unsuspended server and a different node.');
            $nodes=\Pterodactyl\Models\Node::query()->whereIn('id',[$server->node_id,$node_id])->orderBy('id')->lockForUpdate()->get();
            if($nodes->count()!==2)throw new \Pterodactyl\Exceptions\DisplayException('Source or destination node is unavailable.');
            $node=$nodes->firstWhere('id',$node_id);
            if($node->maintenance_mode)throw new \Pterodactyl\Exceptions\DisplayException('Destination node is in maintenance.');
            if($correlated && ($node->scheme!=='https'||$server->node->scheme!=='https'))throw new \Pterodactyl\Exceptions\DisplayException('Correlated transfer requires TLS on both nodes.');
            // Count both current bindings and other pending inbound reservations.
            $bound=Server::query()->where('node_id',$node_id)->sharedLock()->get(['memory','disk']);
            $pending=Server::query()->join('server_transfers as t','t.server_id','=','servers.id')->where('t.new_node',$node_id)->whereNull('t.successful')->sharedLock()->get(['servers.memory','servers.disk']);
            $node->sum_memory=$bound->sum('memory')+$pending->sum('memory');$node->sum_disk=$bound->sum('disk')+$pending->sum('disk');
            if($correlated ? (!\Pterodactyl\Services\NodeAevor\Stage10\TransferPolicy::capacity($node->memory,(int)$node->memory_overallocate,(int)$node->sum_memory,$server->memory)||!\Pterodactyl\Services\NodeAevor\Stage10\TransferPolicy::capacity($node->disk,(int)$node->disk_overallocate,(int)$node->sum_disk,$server->disk)) : !$node->isViable($server->memory,$server->disk))throw new \Pterodactyl\Exceptions\DisplayException('Destination capacity is no longer available.');
            if($correlated && ($server->memory<=0||$server->disk<=0||$bound->contains(fn($s)=>$s->memory<=0||$s->disk<=0)||$pending->contains(fn($s)=>$s->memory<=0||$s->disk<=0)))throw new \Pterodactyl\Exceptions\DisplayException('Correlated transfer requires bounded destination resource budgets.');
            $rows=\Pterodactyl\Models\Allocation::query()->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
            if(!\Pterodactyl\Services\NodeAevor\Stage09\ProvisioningPolicy::allocationsAvailable($ids,$rows,$node_id))throw new \Pterodactyl\Exceptions\DisplayException('One or more destination allocations are unavailable.');
            $transfer=new ServerTransfer();
            $transfer->server_id=$server->id;$transfer->old_node=$server->node_id;$transfer->new_node=$node_id;
            $transfer->old_allocation=$server->allocation_id;$transfer->new_allocation=$allocation_id;
            $transfer->old_additional_allocations=$server->allocations()->where('node_id',$server->node_id)->where('id','!=',$server->allocation_id)->pluck('id')->values()->all();
            $transfer->new_additional_allocations=$additional_allocations;$transfer->successful=null;
            $oldIds=array_merge([$transfer->old_allocation],$transfer->old_additional_allocations);
            $oldRows=\Pterodactyl\Models\Allocation::query()->whereIn('id',$oldIds)->orderBy('id')->lockForUpdate()->get();
            if(!\Pterodactyl\Services\NodeAevor\Stage10\TransferPolicy::owned($oldIds,$oldRows,$server->node_id,$server->id))throw new \Pterodactyl\Exceptions\DisplayException('Source allocation ownership is inconsistent.');
            if($correlated)$transfer->nodeaevor_attempt=bin2hex(random_bytes(16));
            $transfer->saveOrFail();
            if(\Pterodactyl\Models\Allocation::query()->whereIn('id',$ids)->where('node_id',$node_id)->whereNull('server_id')->update(['server_id'=>$server->id])!==count($ids))throw new \RuntimeException('Allocation reservation changed.');
            \Pterodactyl\Services\NodeAevor\Stage10\TransferHistory::record($transfer,'reserved',$actor);
            if ($fleetId !== null && \Illuminate\Support\Facades\DB::table('nodeaevor_fleet_entries')->where('id',$fleetId)->where('state','claimed')->update(['transfer_id'=>$transfer->id,'state'=>'reserved','updated_at'=>now()]) !== 1) throw new \RuntimeException('Fleet receipt changed.');
            return $transfer;
        },5);
        try {
            if($fleetId!==null)app(\Pterodactyl\Services\NodeAevor\Permissions\RoleStore::class)->assertOwner($actor);
            $token=$this->nodeJWTService->setClaims($correlated?['transfer_attempt'=>$transfer->nodeaevor_attempt]:[])->setExpiresAt(CarbonImmutable::now()->addMinutes(15))->setSubject($server->uuid)->setScopes(JwtScope::ServerTransfer)->handle($transfer->newNode,$server->uuid);
            $this->daemonTransferRepository->setServer($server->fresh())->notify($transfer->newNode,$token,$transfer->nodeaevor_attempt);
        } catch (\Throwable) {
            TransferHistory::record($transfer,'dispatch_uncertain');
            return ['id'=>$transfer->id,'state'=>'uncertain'];
        }
        TransferHistory::record($transfer,'dispatch_acknowledged');
        return ['id'=>$transfer->id,'state'=>'acknowledged'];
    }
}
