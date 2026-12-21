<?php
namespace Pterodactyl\Services\NodeAevor\Stage10;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Serial bounded fleet dispatch. No automatic replay of ambiguous effects. */
final class FleetExecution
{
 public function __construct(private RoleStore $roles,private TransferDispatch $dispatch){}
 public static function enabled():bool {return config('nodeaevor.stage10.fleet_execution')&&config('nodeaevor.stage10.correlated_transfer');}
 public function create(int $actor,array $plan,string $reviewed):string {
  if(!self::enabled()||!hash_equals($plan['digest'],$reviewed))throw new ConflictHttpException('Plan changed or fleet execution disabled. Review again.');
  $entries=array_values(array_filter($plan['entries'],fn($e)=>$e['state']==='candidate'));
  if(!$entries)throw new ConflictHttpException('No eligible servers in this preview.');
  $batch=(string)Str::uuid();
  DB::transaction(function()use($actor,$plan,$entries,$batch){
   $this->roles->assertOwner($actor);
   foreach($entries as $e){
    $s=Server::query()->whereKey($e['server_id'])->lockForUpdate()->firstOrFail();
    if($s->node_id!==$plan['source']||$s->status!==null||$s->memory!==$e['memory']||$s->disk!==$e['disk']||$s->transfer()->exists()||DB::table('nodeaevor_fleet_entries')->where('server_id',$s->id)->whereIn('state',['queued','claimed','reserved','uncertain'])->exists())throw new ConflictHttpException('Reviewed server changed or already has a fleet operation.');
    DB::table('nodeaevor_fleet_entries')->insert(['id'=>(string)Str::uuid(),'batch'=>$batch,'actor_id'=>$actor,'server_id'=>$s->id,'source_node'=>$plan['source'],'target_node'=>$plan['target'],'memory'=>$e['memory'],'disk'=>$e['disk'],'allocation_ids'=>json_encode($e['allocation_ids'],JSON_THROW_ON_ERROR),'state'=>'queued','created_at'=>now(),'updated_at'=>now()]);
   }
  },5);return $batch;
 }
 public function cancel(int $actor,string $batch):void {
  DB::transaction(function()use($actor,$batch){$this->roles->assertOwner($actor);DB::table('nodeaevor_fleet_entries')->where('batch',$batch)->whereIn('state',['queued','claimed'])->whereNull('transfer_id')->update(['state'=>'cancelled','updated_at'=>now()]);});
 }
 public function poll():void {
  if(!self::enabled())return;
  // Reconcile only exact linked attempts. Never infer outcome from elapsed time.
  foreach(DB::table('nodeaevor_fleet_entries')->whereIn('state',['reserved','uncertain'])->whereNotNull('transfer_id')->orderBy('updated_at')->limit(100)->get() as $row){
   $t=ServerTransfer::query()->find($row->transfer_id);$s=Server::query()->find($row->server_id);
   $state=FleetState::outcome($row,$t,$s);
   if($state!==null)DB::table('nodeaevor_fleet_entries')->where('id',$row->id)->whereIn('state',['reserved','uncertain'])->update(['state'=>$state,'updated_at'=>now()]);
   else DB::table('nodeaevor_fleet_entries')->where('id',$row->id)->whereIn('state',['reserved','uncertain'])->update(['updated_at'=>now()]);
  }
  // A killed worker before reservation has no safe automatic retry. Leave claimed visible.
  $row=DB::transaction(function(){
   // Lock the first queued row across workers, and stop if any ambiguous/in-flight effect exists.
   $r=DB::table('nodeaevor_fleet_entries')->where('state','queued')->orderBy('created_at')->orderBy('id')->lockForUpdate()->first();
   if(!$r||(int)$r->next_attempt_at>time()||DB::table('nodeaevor_fleet_entries')->whereIn('state',['claimed','reserved','uncertain'])->lockForUpdate()->first())return null;
   if(DB::table('nodeaevor_fleet_entries')->where('batch',$r->batch)->whereIn('state',['failed','blocked'])->exists())return null;
   DB::table('nodeaevor_fleet_entries')->where('id',$r->id)->update(['state'=>'claimed','attempts'=>(int)$r->attempts+1,'updated_at'=>now()]);$r->attempts=(int)$r->attempts+1;return $r;
  },5);
  if(!$row)return;
  try{
   $this->roles->assertOwner((int)$row->actor_id);
   $ids=json_decode($row->allocation_ids,true,512,JSON_THROW_ON_ERROR);
   $s=Server::query()->findOrFail($row->server_id);
   $this->dispatch->start($s,['node_id'=>$row->target_node,'allocation_id'=>$ids[0],'allocation_additional'=>array_slice($ids,1)],(int)$row->actor_id,$row->id,(int)$row->source_node);
  }catch(\Throwable $e){
   // Only a known rolled-back database contention error BEFORE a linked reservation may retry.
   $transient=$e instanceof \Illuminate\Database\QueryException && in_array((int)($e->errorInfo[1]??0),[1205,1213],true);
   $delay=FleetState::retryDelay((int)$row->attempts,$transient);
   if($delay!==null){DB::table('nodeaevor_fleet_entries')->where('id',$row->id)->where('state','claimed')->whereNull('transfer_id')->update(['state'=>'queued','next_attempt_at'=>time()+$delay,'updated_at'=>now()]);return;}
   // If reserve committed, preserve its exact linked transfer. Otherwise no dispatch happened.
   DB::table('nodeaevor_fleet_entries')->where('id',$row->id)->where('state','claimed')->whereNull('transfer_id')->update(['state'=>'blocked','updated_at'=>now()]);
  }
 }
}
