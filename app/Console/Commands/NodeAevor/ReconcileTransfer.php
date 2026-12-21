<?php
namespace Pterodactyl\Console\Commands\NodeAevor;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Node;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Services\NodeAevor\Stage10\TransferHistory;
use Pterodactyl\Services\NodeAevor\Stage10\TransferPolicy;

final class ReconcileTransfer extends Command
{
    protected $signature='nodeaevor:transfer-reconcile {attempt : Exact correlated transfer ID} {--confirmed-offline : Both daemons and all writers stopped; destination quarantined}';
    protected $description='Inspect a correlated transfer or retire an independently verified stopped transfer without deleting data';

    public function handle():int
    {
        $attempt=(string)$this->argument('attempt');
        if(!preg_match('/\A[a-f0-9]{32}\z/',$attempt)){ $this->error('Invalid attempt ID.');return self::FAILURE; }
        $observed=ServerTransfer::query()->where('nodeaevor_attempt',$attempt)->first();
        if(!$observed){$this->error('No matching transfer.');return self::FAILURE;}
        $server=Server::query()->find($observed->server_id);
        if(!$server){$this->error('Server no longer exists; retain evidence.');return self::FAILURE;}
        $this->line(json_encode(['transfer_id'=>$observed->id,'server_id'=>$server->id,'source'=>$observed->old_node,'target'=>$observed->new_node,'authoritative_node'=>$server->node_id,'successful'=>$observed->successful,'new_allocations'=>array_merge([$observed->new_allocation],$observed->new_additional_allocations??[])],JSON_THROW_ON_ERROR));
        if(!$this->option('confirmed-offline'))return self::SUCCESS;
        if($observed->successful!==null||!$this->input->isInteractive()||!$this->confirm('Have you stopped both Wings daemons and all server/transfer writers, confirmed no dispatch is outstanding, verified the original data and quarantined the destination?'))return self::FAILURE;
        $ok=DB::transaction(function()use($observed,$attempt){
            $s=Server::query()->whereKey($observed->server_id)->lockForUpdate()->first();
            $t=ServerTransfer::query()->whereKey($observed->id)->lockForUpdate()->first();
            if(!$s||!$t||!TransferPolicy::attempt($t->nodeaevor_attempt,$attempt)||$t->successful!==null||$s->node_id!==$t->old_node||$s->allocation_id!==$t->old_allocation)return false;
            Node::query()->whereIn('id',[$t->old_node,$t->new_node])->orderBy('id')->lockForUpdate()->get();
            $old=array_merge([$t->old_allocation],$t->old_additional_allocations??[]);$new=array_merge([$t->new_allocation],$t->new_additional_allocations??[]);
            $rows=Allocation::query()->whereIn('id',array_merge($old,$new))->orderBy('id')->lockForUpdate()->get();
            if(!TransferPolicy::owned($old,$rows->where('node_id',$t->old_node),$t->old_node,$s->id)||!TransferPolicy::owned($new,$rows->where('node_id',$t->new_node),$t->new_node,$s->id))return false;
            Allocation::query()->whereIn('id',$new)->where('node_id',$t->new_node)->where('server_id',$s->id)->update(['server_id'=>null]);
            $t->forceFill(['successful'=>false])->saveOrFail();TransferHistory::record($t,'operator_reconciled_failed');return true;
        },5);
        $this->line($ok?'Pending transfer marked failed; original binding retained. No data removed. Review before restarting either node.':'No reservation changed. Reconcile ownership independently.');return $ok?self::SUCCESS:self::FAILURE;
    }
}
