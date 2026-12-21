<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\ServerTransfer;
final class TransferHistory
{
    public static function record(ServerTransfer $t,string $event,?int $actor=null): void
    {
        if(!config('nodeaevor.stage10.transfer_history') && !$t->nodeaevor_attempt)return;
        if(!in_array($event,['reserved','dispatch_acknowledged','dispatch_uncertain','source_uncertain','committed','failed','cleanup_requested','cleanup_uncertain','operator_reconciled_failed'],true))throw new \InvalidArgumentException('Invalid transfer event.');
        DB::table('nodeaevor_transfer_events')->insertOrIgnore(['transfer_id'=>$t->id,'server_id'=>$t->server_id,'source_node'=>$t->old_node,'target_node'=>$t->new_node,'actor_id'=>$actor,'event'=>$event,'created_at'=>now()]);
    }
}
