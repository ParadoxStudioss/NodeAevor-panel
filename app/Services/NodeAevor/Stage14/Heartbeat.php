<?php
namespace Pterodactyl\Services\NodeAevor\Stage14;
use Illuminate\Support\Facades\DB;

final class Heartbeat {
 public static function state(array $beats,int $now,int $stale,int $nodes,int $unobserved):array {
  $components=[];foreach(['scheduler','delivery','probe'] as $name){$v=$beats[$name]??null;$components[$name]=$name==='probe'&&$nodes===0?'not_required':(!is_numeric($v)||$v>$now?'unknown':($now-$v>$stale?'stale':'recent'));}
  $components['coverage']=$nodes===0?'not_required':($unobserved>0?'stale':'recent');$healthy=count(array_diff($components,['recent','not_required']))===0;return ['status'=>$healthy?'healthy':'degraded','observed_at'=>$now,'components'=>$components];
 }
 public static function inspect():array {
  $now=time();$stale=max(180,min(3600,(int)config('nodeaevor.stage14.heartbeat_stale',300)));$beats=DB::table(Incidents::HEART)->pluck('observed','component')->all();
  $nodes=DB::table('nodes')->count();$unobserved=DB::table('nodes as n')->leftJoin('nodeaevor_node_health as h','h.node_id','=','n.id')->where(fn($q)=>$q->whereNull('h.observed_at')->orWhere('h.observed_at','<',$now-$stale))->count();
  $out=self::state($beats,$now,$stale,$nodes,$unobserved);
  $queue=DB::table(\Pterodactyl\Services\NodeAevor\Stage13\Communications::O)->where('state','queued')->where('due','<',$now-$stale)->exists();$out['components']['outbox']=$queue?'stale':'recent';if($queue)$out['status']='degraded';$configuration=DB::table('nodeaevor_node_health')->whereIn('outcome',['auth','configuration'])->where('observed_at','>=',$now-$stale)->exists();$out['components']['probe_configuration']=$configuration?'configuration_issue':'recent';if($configuration)$out['status']='degraded';return $out;
 }
}
