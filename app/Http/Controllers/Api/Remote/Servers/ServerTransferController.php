<?php

namespace Pterodactyl\Http\Controllers\Api\Remote\Servers;

use Illuminate\Http\Request;
use Pterodactyl\Models\Node;
use Webmozart\Assert\Assert;
use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Models\Allocation;
use Illuminate\Support\Facades\Log;
use Pterodactyl\Models\ServerTransfer;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Exceptions\Http\HttpForbiddenException;
use Pterodactyl\Repositories\Eloquent\ServerRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

class ServerTransferController extends Controller
{
    /**
     * ServerTransferController constructor.
     */
    public function __construct(
        private ConnectionInterface $connection,
        private ServerRepository $repository,
        private DaemonServerRepository $daemonServerRepository,
    ) {
    }

    public function failure(Request $request,string $uuid): JsonResponse { return $this->finish($request,$uuid,false); }
    public function success(Request $request,string $uuid): JsonResponse { return $this->finish($request,$uuid,true); }

    private function finish(Request $request,string $uuid,bool $success): JsonResponse
    {
        Assert::isInstanceOf($node=$request->attributes->get('node'),Node::class);
        $attempt=$request->input('transfer_attempt');
        $server=$this->repository->getByUuid($uuid);
        [$server,$transfer,$outcome]=$this->connection->transaction(function()use($server,$node,$attempt,$success){
            $server=\Pterodactyl\Models\Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            $q=ServerTransfer::query()->where('server_id',$server->id);
            if(is_string($attempt)&&preg_match('/\A[a-f0-9]{32}\z/',$attempt))$q->where('nodeaevor_attempt',$attempt);
            else $q->whereNull('successful');
            $t=$q->orderByDesc('id')->lockForUpdate()->first();
            if(!$t)throw new ConflictHttpException('No matching transfer.');
            if($node->id!==$t->new_node && ($success||$node->id!==$t->old_node))throw new HttpForbiddenException('Requesting node does not have permission to access this server.');
            if($t->successful!==null && $server->transfer()->exists())throw new ConflictHttpException('Another transfer is in progress.');
            $outcome=\Pterodactyl\Services\NodeAevor\Stage10\TransferPolicy::callback($t,$node->id,$attempt,$success,$server->node_id);
            if($outcome==='reject')throw new ConflictHttpException('Transfer callback does not match the current authoritative attempt.');
            if($outcome==='duplicate')return [$server,$t,$outcome];
            if($outcome==='uncertain'){
                \Pterodactyl\Services\NodeAevor\Stage10\TransferHistory::record($t,'source_uncertain');
                return [$server,$t,$outcome];
            }
            Node::query()->whereIn('id',[$t->old_node,$t->new_node])->orderBy('id')->lockForUpdate()->get();
            $old=array_merge([$t->old_allocation],$t->old_additional_allocations??[]);$new=array_merge([$t->new_allocation],$t->new_additional_allocations??[]);
            $rows=Allocation::query()->whereIn('id',array_merge($old,$new))->orderBy('id')->lockForUpdate()->get();
            if($server->allocation_id!==$t->old_allocation || !\Pterodactyl\Services\NodeAevor\Stage10\TransferPolicy::owned($old,$rows->where('node_id',$t->old_node),$t->old_node,$server->id) || !\Pterodactyl\Services\NodeAevor\Stage10\TransferPolicy::owned($new,$rows->where('node_id',$t->new_node),$t->new_node,$server->id))throw new ConflictHttpException('Transfer allocation ownership changed.');
            if($outcome==='commit'){
                $server->update(['allocation_id'=>$t->new_allocation,'node_id'=>$t->new_node]);
                Allocation::query()->whereIn('id',$old)->where('server_id',$server->id)->update(['server_id'=>null]);
            }else{
                Allocation::query()->whereIn('id',$new)->where('server_id',$server->id)->update(['server_id'=>null]);
            }
            $t->forceFill(['successful'=>$success])->saveOrFail();
            \Pterodactyl\Services\NodeAevor\Stage10\TransferHistory::record($t,$success?'committed':'failed');
            return [$server,$t,$outcome];
        },5);
        if($outcome==='commit' && $transfer->nodeaevor_attempt===null){
            // The new binding is already durable. A failed cleanup is not a failed transfer.
            try {
                $this->daemonServerRepository->setServer($server)->setNode($transfer->oldNode)->delete();
                \Pterodactyl\Services\NodeAevor\Stage10\TransferHistory::record($transfer,'cleanup_requested');
            }catch(DaemonConnectionException $e){
                Log::warning('Transfer source cleanup uncertain',['transfer_id'=>$transfer->id]);
                \Pterodactyl\Services\NodeAevor\Stage10\TransferHistory::record($transfer,'cleanup_uncertain');
            }
        }
        return new JsonResponse([],Response::HTTP_NO_CONTENT);
    }
}
