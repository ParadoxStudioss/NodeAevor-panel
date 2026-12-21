<?php
namespace Pterodactyl\Services\NodeAevor\Stage14;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Node;
use Pterodactyl\Services\NodeAevor\Stage13\Communications;

final class Incidents {
 public const STATE='nodeaevor_incident_state', HISTORY='nodeaevor_incidents', EVENTS='nodeaevor_incident_events', POLICY='nodeaevor_incident_policies', MAINT='nodeaevor_incident_maintenance', HEART='nodeaevor_incident_heartbeat';
 public static function enabled():bool{return (bool)config('nodeaevor.stage14.enabled')&&Communications::enabled()&&(bool)config('nodeaevor.stage11.enabled');}
 public static function beat(string $component,int $at):void {if(self::enabled()){DB::table(self::HEART)->insertOrIgnore(['component'=>$component,'observed'=>$at]);DB::table(self::HEART)->where('component',$component)->where('observed','<',$at)->update(['observed'=>$at]);}}
 public static function policy(int $node,string $metric):array {
  $global=DB::table(self::POLICY)->where('node_id',0)->where('metric',$metric)->value('document');$local=DB::table(self::POLICY)->where('node_id',$node)->where('metric',$metric)->value('document');
  return IncidentPolicy::settings($metric,array_replace($global?json_decode($global,true,32,JSON_THROW_ON_ERROR):[],$local?json_decode($local,true,32,JSON_THROW_ON_ERROR):[]));
 }
 /** Called inside Monitor's node-lock transaction. State, transition history and outbox commit together. */
 public function observe(Node $node,string $binding,array $result,array $metrics,bool $fresh,int $at):void {
  if(!self::enabled())return;
  $maintenance=$node->maintenance_mode||DB::table(self::MAINT)->where('node_id',$node->id)->whereIn('state',['scheduled','active'])->where('starts','<=',$at)->where('ends','>',$at)->exists();
  foreach(IncidentPolicy::measurements($result,$metrics,$fresh) as $metric=>$value){if($metric==='crash_loop')continue;$this->signal($node,$binding,$metric,$value,$at,$maintenance&&$metric==='reachability');}
  if(($result['outcome']??null)==='ok'&&($crashes=IncidentPolicy::crashSignals($result['crash_signals']??null,$at))&&$crashes['servers']){
   // Resolve the identity and current binding inside the same transaction. Unknown or revoked observations are skipped.
   $servers=DB::table('servers')->where('node_id',$node->id)->whereIn('uuid',array_keys($crashes['servers']))->orderBy('id')->lockForUpdate()->get(['id','uuid','status']);
   foreach($servers as $server){$value=$server->status===null?IncidentPolicy::crashValue($crashes['servers'][$server->uuid]):null;$this->signal($node,hash('sha256',$binding.':'.$server->uuid),'crash_loop',$value,$crashes['observed_at'],false,(int)$server->id);}
  }
  self::beat('probe',$at);
 }
 private function signal(Node $node,string $binding,string $metric,?float $value,int $at,bool $suppressed,int $server=0):void {
  $key=['node_id'=>$server?0:$node->id,'server_id'=>$server,'metric'=>$metric];$row=DB::table(self::STATE)->where($key)->lockForUpdate()->first();$old=$row?json_decode($row->document,true,32,JSON_THROW_ON_ERROR):[];
  if($at<=($old['last']??0))return;
  $policy=self::policy((int)$node->id,$metric);$policyDigest=hash('sha256',json_encode($policy,JSON_THROW_ON_ERROR));
  if($row&&($row->binding!==$binding||($old['policy_digest']??null)!==$policyDigest)){$old['warning_since']=$old['critical_since']=$old['clear_since']=null;}
  if($metric==='reachability'&&!empty($old['last'])&&DB::table(self::MAINT)->where('node_id',$node->id)->whereIn('state',['scheduled','active','ended'])->where('starts','<',$at)->where('ends','>',$old['last'])->exists()){$old['warning_since']=$old['critical_since']=$old['clear_since']=null;}
  [$state,$event]=IncidentPolicy::advance($old,$value,$at,$policy,$suppressed);$state['policy_digest']=$policyDigest;
  if($event==='open'){$state['incident_id']=DB::table(self::HISTORY)->insertGetId(['node_id'=>$node->id,'server_id'=>$server,'metric'=>$metric,'opened'=>$at,'severity'=>$state['severity'],'revision'=>$state['revision'],'observed'=>$at]);}
  if($event&&isset($state['incident_id'])){
   $id=$state['incident_id'];$changes=['revision'=>$state['revision'],'observed'=>$at,'node_id'=>$node->id];if($event==='recovery')$changes+=['closed'=>$at,'resolution'=>'observed_recovery'];else $changes['severity']=$state['severity'];DB::table(self::HISTORY)->where('id',$id)->update($changes);
   DB::table(self::EVENTS)->insert(['incident_id'=>$id,'revision'=>$state['revision'],'kind'=>$event,'observed'=>$at,'detail'=>json_encode(['value'=>$value,'source'=>$server?'verified_crash_history':'observed_daemon_probe','scope'=>$server?'server':'node','confidence'=>'confirmed_observations','candidate_since'=>$event==='recovery'?$state['clear_since']:($event==='escalation'||$state['severity']==='critical'?$state['critical_since']:$state['warning_since']),'flap_count'=>$state['flaps']],JSON_THROW_ON_ERROR)]);
   $severity=$event==='recovery'?'info':$state['severity'];$category=in_array($metric,['reachability','probe_degraded'],true)?'node':'resource';
   $title='Incident #'.$id.': '.$metric.' '.$event;
   $body=$metric==='reachability'?'Daemon reachability changed after repeated observations. This does not establish a physical-host outage.':'A measured '.$metric.' signal met the incident policy.';
   if($event==='recovery')$body.=' Sustained recovery was observed at '.gmdate('Y-m-d H:i:s',$at).' UTC. Confirmed incident duration: '.($at-$state['opened']).' seconds.';
   if($event!=='reminder'||$state['silence_until']<=$at)app(Communications::class)->event('incident:'.$id.':'.$state['revision'],$category,$severity,$server?'server':'node',$server?:((int)$node->id),$title,$body,$at+7*86400,'incident.'.$metric.'.'.$event);
  }elseif($value!==null&&!$suppressed&&!empty($state['active'])&&isset($state['incident_id']))DB::table(self::HISTORY)->where('id',$state['incident_id'])->update(['observed'=>$at,'node_id'=>$node->id]);
  DB::table(self::STATE)->updateOrInsert($key,['binding'=>$binding,'document'=>json_encode($state,JSON_THROW_ON_ERROR)]);
 }
 public function operate(int $actor,int $id,int $revision,string $op,?string $note,int $minutes):void {
  DB::transaction(function()use($actor,$id,$revision,$op,$note,$minutes){DB::table('nodeaevor_ownership')->where('id',1)->lockForUpdate()->first();abort_unless(Communications::currentOwner($actor),403);$initial=DB::table(self::HISTORY)->where('id',$id)->first();abort_unless($initial,404);Node::query()->lockForUpdate()->findOrFail($initial->node_id);$row=DB::table(self::HISTORY)->where('id',$id)->lockForUpdate()->first();abort_unless((int)$row->revision===$revision,409);$state=DB::table(self::STATE)->where('node_id',$row->server_id?0:$row->node_id)->where('server_id',$row->server_id)->where('metric',$row->metric)->lockForUpdate()->first();$s=$state?json_decode($state->document,true,32,JSON_THROW_ON_ERROR):[];$active=($s['incident_id']??null)==$id&&($s['active']??false);
   abort_unless($op==='note'||$active,409);$at=time();$patch=['revision'=>$revision+1];
   if($op==='ack'){$patch+=['ack_at'=>$at,'ack_by'=>$actor];$s['acknowledged']=true;}elseif($op==='silence'){$patch['silence_until']=$at+$minutes*60;$s['silence_until']=$patch['silence_until'];}elseif($op==='close'){abort_unless($note&&$active,422);$patch+=['closed'=>$at,'resolution'=>'operator_review'];$s['active']=false;$s['closed']=$at;$s['severity']=null;$s['warning_since']=$s['critical_since']=$s['clear_since']=null;}
   if($active){$s['revision']=$revision+1;DB::table(self::STATE)->where('node_id',$row->server_id?0:$row->node_id)->where('server_id',$row->server_id)->where('metric',$row->metric)->update(['document'=>json_encode($s,JSON_THROW_ON_ERROR)]);}
   DB::table(self::HISTORY)->where('id',$id)->update($patch);DB::table(self::EVENTS)->insert(['incident_id'=>$id,'revision'=>$revision+1,'kind'=>$op,'observed'=>$at,'actor'=>$actor,'detail'=>$note]);
   if($op==='close')app(Communications::class)->event('incident:'.$id.':'.($revision+1),in_array($row->metric,['reachability','probe_degraded'],true)?'node':'resource','info',$row->server_id?'server':'node',(int)($row->server_id?:$row->node_id),'Incident #'.$id.': operator closure','An authorized operator closed the incident record. Recovery has not been established by the monitor.',time()+7*86400,'incident.'.$row->metric.'.operator_close');
  });
 }
 public function maintenance(int $actor,int $node,int $start,int $end,string $reason,bool $emergency):void {
  DB::transaction(function()use($actor,$node,$start,$end,$reason,$emergency){DB::table('nodeaevor_ownership')->where('id',1)->lockForUpdate()->first();abort_unless(Communications::currentOwner($actor),403);Node::query()->lockForUpdate()->findOrFail($node);abort_if(DB::table(self::MAINT)->where('node_id',$node)->whereIn('state',['scheduled','active'])->where('starts','<',$end)->where('ends','>',$start)->exists(),409,'Overlapping maintenance window.');$id=DB::table(self::MAINT)->insertGetId(['node_id'=>$node,'actor'=>$actor,'starts'=>$start,'ends'=>$end,'reason'=>$reason,'emergency'=>$emergency,'state'=>'scheduled']);$this->maintenanceEvent($id,$node,'scheduled',$start,$end);});
 }
 private function maintenanceEvent(int $id,int $node,string $phase,int $start,int $end):void {app(Communications::class)->event('incident-maintenance:'.$id.':'.$phase,'maintenance','info','node',$node,'Maintenance '.$phase,'Expected daemon reachability interruption, window '.gmdate('Y-m-d H:i',$start).'–'.gmdate('Y-m-d H:i',$end).' UTC. No other incident signals are suppressed.',time()+7*86400,'incident.maintenance.'.$phase);}
 public function cancelMaintenance(int $actor,int $id):void {DB::transaction(function()use($id,$actor){DB::table('nodeaevor_ownership')->where('id',1)->lockForUpdate()->first();abort_unless(Communications::currentOwner($actor),403);$r=DB::table(self::MAINT)->where('id',$id)->first();abort_unless($r,404);Node::query()->lockForUpdate()->findOrFail($r->node_id);$r=DB::table(self::MAINT)->where('id',$id)->lockForUpdate()->first();abort_unless(in_array($r->state,['scheduled','active'],true),409);DB::table(self::MAINT)->where('id',$id)->update(['state'=>'cancelled']);$this->maintenanceEvent($id,$r->node_id,'cancel',$r->starts,$r->ends);Communications::audit($actor,'incident_maintenance_cancel',$id);});}
 public function tick():void {
  if(!self::enabled())return;$at=time();$due=DB::table(self::MAINT)->where(fn($q)=>$q->where('state','scheduled')->where('starts','<=',$at)->orWhere(fn($q)=>$q->where('state','active')->where('ends','<=',$at)))->orderBy('id')->limit(100)->get();
  foreach($due as $item)DB::transaction(function()use($item,$at){if(!Node::query()->lockForUpdate()->find($item->node_id))return;$r=DB::table(self::MAINT)->where('id',$item->id)->lockForUpdate()->first();if(!$r||!in_array($r->state,['scheduled','active'],true))return;if($r->ends<=$at){DB::table(self::MAINT)->where('id',$r->id)->update(['state'=>'ended']);$this->maintenanceEvent($r->id,$r->node_id,'end',$r->starts,$r->ends);}elseif($r->state==='scheduled'&&$r->starts<=$at){DB::table(self::MAINT)->where('id',$r->id)->update(['state'=>'active']);$this->maintenanceEvent($r->id,$r->node_id,'start',$r->starts,$r->ends);}});
  self::beat('scheduler',$at);
 }
}
