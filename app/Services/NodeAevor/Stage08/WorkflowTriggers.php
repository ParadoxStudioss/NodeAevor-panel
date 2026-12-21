<?php
namespace Pterodactyl\Services\NodeAevor\Stage08;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Jobs\Schedule\TickWorkflowRun;
final class WorkflowTriggers {
 private const TABLE='nodeaevor_workflow_triggers';private const RECEIPTS='nodeaevor_workflow_trigger_receipts';
 public function __construct(private WorkflowExecutor $executor){}
 public function create(Server $server,User $actor,string $name,string $kind,WorkflowDefinition $definition,?string $cron,?string $timezone,?string $event):array {
  if(!in_array($kind,['cron','event','webhook'],true)||trim($name)===''||strlen($name)>100){throw new \InvalidArgumentException('Invalid trigger.');}
  $this->executor->authorize($server,$actor,$definition);$next=null;$secret=null;
  if($kind==='cron'){$next=WorkflowTriggerPolicy::next($cron??'', $timezone??'',new \DateTimeImmutable('now'));}
  else{if(!is_string($event)||!preg_match('/\A[a-z][a-z0-9_.-]{0,63}\z/D',$event)){throw new \InvalidArgumentException('Invalid event kind.');}$secret=bin2hex(random_bytes(32));}
  $id=bin2hex(random_bytes(16));DB::transaction(function()use($server,$actor,$id,$name,$kind,$definition,$cron,$timezone,$event,$next,$secret){Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();if(DB::table(self::TABLE)->where('server_id',$server->id)->count()>=100){throw new DisplayException('Trigger quota reached.');}DB::table(self::TABLE)->insert(['id'=>$id,'server_id'=>$server->id,'actor_id'=>$actor->id,'name'=>$name,'kind'=>$kind,'definition'=>Crypt::encryptString(json_encode($definition->exportPrivate(),JSON_THROW_ON_ERROR)),'cron'=>$kind==='cron'?$cron:null,'timezone'=>$kind==='cron'?$timezone:null,'event_kind'=>$kind==='cron'?null:$event,'secret'=>$secret?Crypt::encryptString($secret):null,'enabled'=>true,'next_run_at'=>$next?->format('Y-m-d H:i:s'),'created_at'=>now(),'updated_at'=>now()]);});
  return ['id'=>$id,'secret'=>$secret,'next_run_at'=>$next?->format(DATE_ATOM)];
 }
 public function signed(Server $server,string $id,string $body,string $ts,string $signature):array {
  $row=DB::table(self::TABLE)->where('server_id',$server->id)->where('id',$id)->where('enabled',true)->first();abort_if(!$row||!in_array($row->kind,['event','webhook'],true),404);
  try{$event=WorkflowTriggerPolicy::signedEvent(Crypt::decryptString($row->secret),$body,$ts,$signature,time());}catch(\Throwable){abort(403,'Invalid event authentication.');}
  abort_unless($event['event']===$row->event_kind,422,'Event kind mismatch.');return $this->fire($id,$event['event_id'],false);
 }
 public function poll():void {
  $ids=DB::table(self::TABLE)->where('enabled',true)->where('kind','cron')->where('next_run_at','<=',gmdate('Y-m-d H:i:s'))->orderBy('next_run_at')->limit(50)->pluck('id');
  foreach($ids as $id){try{$this->fire($id,'',true);}catch(\Throwable){/* No secret-bearing exception or definition in logs. Operator can inspect due state. */}}
 }
 /** Internal, already authenticated resource events. Never dispatch raw payload from a user. */
 public function resourceEvent(object $event):void {
  if(!in_array($event->kind,ResourceEvents::BACKUP_KINDS,true)){throw new \InvalidArgumentException('Unknown resource event.');}
  $ids=DB::table(self::TABLE)->where('server_id',$event->server_id)->where('kind','event')->where('event_kind',$event->kind)->where('enabled',true)->where('created_at','<=',$event->created_at)->orderBy('id')->limit(100)->pluck('id');
  foreach($ids as $id){$this->fire($id,'resource-'.$event->id,false);}
 }
 private function fire(string $id,string $eventId,bool $cron):array {
  // Consistent lock order: server row, then trigger row. Workflow start reuses server lock.
  $source=DB::table(self::TABLE)->where('id',$id)->first();if(!$source){return ['state'=>'unavailable'];}
  $result=DB::transaction(function()use($source,$id,$eventId,$cron){
   $server=Server::query()->whereKey($source->server_id)->lockForUpdate()->first();$row=DB::table(self::TABLE)->where('id',$id)->lockForUpdate()->first();if(!$server||!$row||!$row->enabled||($cron!==($row->kind==='cron'))){return ['state'=>'unavailable'];}
   if($cron){$due=new \DateTimeImmutable($row->next_run_at,new \DateTimeZone('UTC'));if($due->getTimestamp()>time()){return ['state'=>'not_due'];}$eventId='cron-'.$due->getTimestamp();$next=WorkflowTriggerPolicy::next($row->cron,$row->timezone,new \DateTimeImmutable('now'));DB::table(self::TABLE)->where('id',$id)->update(['next_run_at'=>$next->format('Y-m-d H:i:s'),'updated_at'=>now()]);}
   $old=DB::table(self::RECEIPTS)->where('trigger_id',$id)->where('event_id',$eventId)->first();if($old){return ['state'=>'duplicate','run_id'=>$old->run_id];}
   if(DB::table(self::RECEIPTS)->where('trigger_id',$id)->count()>=10000){DB::table(self::TABLE)->where('id',$id)->update(['enabled'=>false]);return ['state'=>'quota_disabled'];}
   $actor=User::query()->find($row->actor_id);$state='denied';$run=null;
   if($actor&&$actor->can('schedule.update',$server)){try{$definition=WorkflowDefinition::fromJson(Crypt::decryptString($row->definition));$run=$this->executor->start($server,$actor,$definition);$state='admitted';}catch(DisplayException){$state='skipped_busy';}catch(\InvalidArgumentException){$state='denied';}}
   DB::table(self::RECEIPTS)->insert(['trigger_id'=>$id,'event_id'=>$eventId,'state'=>$state,'run_id'=>$run,'created_at'=>now()]);return ['state'=>$state,'run_id'=>$run];
  });
  if($result['state']==='admitted'){try{dispatch(new TickWorkflowRun($result['run_id']));}catch(\Throwable){}}
  return $result;
 }
}
