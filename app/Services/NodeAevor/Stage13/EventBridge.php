<?php
namespace Pterodactyl\Services\NodeAevor\Stage13;
use Illuminate\Support\Facades\DB;

/** Only approved, redacted projections leave the original audit streams. */
final class EventBridge {
 public function __construct(private Communications $communications){}
 public function poll():void {
  // Bounded recent-event reconciliation, not a high-water cursor: concurrent source commits cannot hide older IDs.
  $now=time();DB::table('nodeaevor_notice_bridge')->insertOrIgnore(['id'=>1,'started_at'=>$now]);$since=(int)DB::table('nodeaevor_notice_bridge')->where('id',1)->value('started_at');
  $sources=[
   'health'=>['nodeaevor_node_health_events','observed_at',true,['id','node_id','kind','state','observed_at']],
   'security'=>['nodeaevor_security_events','occurred_at',true,['id','user_id','kind','occurred_at']],
   'backup'=>['nodeaevor_resource_events','created_at',false,['id','server_id','kind','created_at']],
   'audit'=>['nodeaevor_settings_events','created_at',false,['id','actor_id','operation','created_at']],
   'transfer'=>['nodeaevor_transfer_events','created_at',false,['id','server_id','event','created_at']],
   'install'=>['nodeaevor_install_events','created_at',false,['id','server_id','event','created_at']],
   'workflow'=>['nodeaevor_workflow_events','created_at',false,['id','server_id','kind','created_at']],
  ];
  foreach($sources as $source=>[$table,$date,$epoch,$columns]){
   $rows=DB::table($table.' as src')->where('src.'.$date,'>=',$epoch?$since:gmdate('Y-m-d H:i:s',$since))->whereNotExists(fn($q)=>$q->selectRaw('1')->from('nodeaevor_notice_ingested')->where('source',$source)->whereColumn('source_id','src.id'))->orderBy('src.id')->limit(50)->get($columns);
   foreach($rows as $row)DB::transaction(function()use($source,$row,$date,$epoch){
    if(DB::table('nodeaevor_notice_ingested')->insertOrIgnore(['source'=>$source,'source_id'=>$row->id,'created_at'=>time()])!==1)return;
    $observed=$epoch?(int)$row->$date:strtotime($row->$date.' UTC');if(!$observed||$observed<time()-7*86400)return;
    // Consume raw health transitions without delivery while Stage 14 owns the lifecycle, including across rollback.
    if($source==='health'&&\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled())return;
    $p=self::project($source,$row);if(!$p)return;[$category,$severity,$scope,$target,$title,$body]=$p;
    $this->communications->event('source:'.$source.':'.$row->id,$category,$severity,$scope,$target,$title,$body,$observed+7*86400,self::kind($source,$row));
   });
  }
 }
 public static function project(string $source,object $row):?array {
  return match($source){
   'health'=>str_starts_with($row->kind,'threshold_') ? ['resource',$row->state==='above'?'warning':'info','node',(int)$row->node_id,'Node resource threshold',$row->state==='above'?'A measured resource crossed its configured warning threshold.':'A measured resource returned below its warning threshold.'] : [$row->state==='maintenance'?'maintenance':'node',in_array($row->state,['unreachable','configuration'],true)?'critical':(in_array($row->state,['degraded','suspect','stale'],true)?'warning':'info'),'node',(int)$row->node_id,'Node monitoring state','Observed daemon monitoring state: '.self::label($row->state).'. This does not establish a physical-host outage.'],
   'security'=>['security','warning','user',(int)$row->user_id,'Account security event','An account security action was recorded: '.self::label($row->kind).'. Review your account security history.'],
   'backup'=>['backup',$row->kind==='backup.completed'?'info':'warning','server',(int)$row->server_id,'Backup status','Backup event: '.self::label($row->kind).'.'],
   'audit'=>['audit','info','user',(int)$row->actor_id,'Administrative settings changed','A settings change was recorded in the administrative audit history.'],
   'transfer'=>['server',str_contains($row->event,'uncertain')||str_contains($row->event,'failed')?'warning':'info','server',(int)$row->server_id,'Transfer status','Server transfer event: '.self::label($row->event).'.'],
   'install'=>['server',str_contains($row->event,'fail')?'warning':'info','server',(int)$row->server_id,'Installation status','Installation event: '.self::label($row->event).'.'],
   'workflow'=>[match($row->kind){'update_request'=>'update','maintenance'=>'maintenance',default=>'automation'},'info','server',(int)$row->server_id,'Workflow event','A registered workflow '.self::label($row->kind).' request was recorded. This is not confirmation of external execution.'],
   default=>null};
 }
 public static function kind(string $source,object $row):string {
  $kind=match($source){'health'=>$row->kind==='health'?'node.'.$row->state:'resource.'.str_replace('threshold_','',$row->kind).'.'.$row->state,'security','backup'=>$row->kind,'audit'=>'audit.settings.'.$row->operation,'transfer'=>'server.transfer.'.$row->event,'install'=>'server.install.'.$row->event,'workflow'=>'workflow.'.$row->kind,default=>'event'};
  return preg_match('/\A[a-z0-9][a-z0-9._-]{0,79}\z/',$kind)?$kind:'event';
 }
 private static function label(string $value):string{return preg_match('/\A[a-z0-9._-]{1,64}\z/',$value)?str_replace(['.','_','-'],' ',$value):'unclassified';}
}
