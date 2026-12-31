<?php
namespace Pterodactyl\Services\NodeAevor\Stage11;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Node;
use Pterodactyl\Jobs\Telemetry\PollNode;

final class Monitor
{
    public static function enabled():bool{return (bool)config('nodeaevor.stage11.enabled');}
    public static function binding(Node $n):string{return hash('sha256',implode('|',[$n->uuid,$n->getConnectionAddress(),$n->daemon_token_id,$n->daemon_token]));}
    public static function decode(?string $v):array{return $v?json_decode($v,true,32,JSON_THROW_ON_ERROR):[];}
    public static function stale():int{return max(180,min(3600,(int)config('nodeaevor.stage11.stale_seconds',300)));}
    /** The worker clock cannot renew a cached or mismatched producer sample. */
    public static function expiresAt(int $observed, array $sample, array $metrics, int $now): int
    {
        $at = $sample['sampled_at'] ?? null;
        if (!is_int($at) || $at <= 0 || $at > $now || $observed > $now || ($metrics['sampled_at'] ?? null) !== $at) {
            return 0;
        }

        return min($at, $observed) + self::stale();
    }

    public function schedule():void {
        if(!self::enabled())return;
        $now=time();$driver=config('queue.connections.'.config('queue.default').'.driver');if(!in_array($driver,['database','redis','sqs','beanstalkd'],true))return;
        $ids=DB::table('nodes as n')->leftJoin('nodeaevor_node_health as h','h.node_id','=','n.id')->where(fn($q)=>$q->whereNull('h.next_poll')->orWhere('h.next_poll','<=',$now))->orderByRaw('COALESCE(h.next_poll, 0)')->orderBy('n.id')->limit(max(1,min(30,(int)config('nodeaevor.stage11.batch',10))))->pluck('n.id');
        foreach ($ids as $id) {
            $job = new PollNode((int) $id, $now);
            if (config('nodeaevor.stage11.shared_queue')) {
                $job->onQueue(null); // Resolve the connection's normal queue, including custom worker names.
            }
            dispatch($job);
        }
        // Bounded starvation events, once per stale period, with no assertion of host downtime.
        $stale=DB::table('nodeaevor_node_health as h')->join('nodes as n','n.id','=','h.node_id')->where('n.maintenance_mode',false)->where('h.observed_at','<',$now-self::stale())->where('h.health','!=','stale')->orderBy('h.observed_at')->limit(100)->pluck('h.node_id');
        foreach($stale as $id)DB::transaction(function()use($id,$now){$h=DB::table('nodeaevor_node_health')->where('node_id',$id)->lockForUpdate()->first();if(!$h||$h->health==='stale'||$h->observed_at>=$now-self::stale())return;DB::table('nodeaevor_node_health')->where('node_id',$id)->update(['health'=>'stale']);self::event((int)$id,$now,'health','stale',['last_observed_at'=>$h->observed_at,'reason'=>'no_recent_probe']);});
        $this->prune();
    }
    private static function event(int $id,int $now,string $kind,string $state,array $evidence):void {DB::table('nodeaevor_node_health_events')->insert(['node_id'=>$id,'observed_at'=>$now,'kind'=>$kind,'state'=>$state,'evidence'=>json_encode($evidence,JSON_THROW_ON_ERROR)]);}
    public function poll(int $id,NodeProbe $probe):void {
        if(!self::enabled())return;
        $lock=Cache::lock('nodeaevor:telemetry:'.$id,35);if(!$lock->get())return;
        try{$node=Node::query()->find($id);if(!$node)return;$binding=self::binding($node);$previous=DB::table('nodeaevor_node_health')->where('node_id',$id)->first();if($previous&&$previous->binding===$binding&&$previous->next_poll>time())return;
            $result=$probe->read($node);$now=time();
            DB::transaction(function()use($id,$binding,$result,$now){
                $fresh=Node::query()->lockForUpdate()->find($id);if(!$fresh||self::binding($fresh)!==$binding)return;
                $old=DB::table('nodeaevor_node_health')->where('node_id',$id)->lockForUpdate()->first();if($old&&$old->observed_at>=$now)return;
                // A credential or endpoint change invalidates all live baseline state. Historical records remain tied to the node ID.
                if($old&&$old->binding!==$binding)$old=null;
                $ok=$result['outcome']==='ok';$fail=$ok?0:min(1000,($old->failures??0)+1);$good=$ok?min(1000,($old->successes??0)+1):0;$slow=$ok&&$result['latency']>max(100,min(10000,(int)config('nodeaevor.stage11.slow_ms',1000)))?min(1000,($old->slow??0)+1):0;
                $health=TelemetryPolicy::health($result['outcome'],$fail,$good,$slow,$fresh->maintenance_mode,max(2,min(10,(int)config('nodeaevor.stage11.failure_threshold',3))));
                $inv=$ok?($result['inventory']??[]):self::decode($old->inventory??null);$sample=$result['sample']??null;$base=self::decode($old->sample??null);$metrics=self::decode($old->metrics??null);$previousMetrics=$metrics;$new=false;
                if($sample&&(!$base||$sample['sampled_at']>$base['sampled_at'])){
                    $metrics=TelemetryPolicy::metrics($sample,$base?:null);$metrics['score']=TelemetryPolicy::score($metrics,(float)$result['latency']);
                    // A fixed minute bucket per node/boot prevents duplicate windows even if samples are retried.
                    $bucket=intdiv($sample['sampled_at'],60)*60;
                    $new=DB::table('nodeaevor_node_samples')->insertOrIgnore(['node_id'=>$id,'boot'=>$sample['boot'],'sampled_at'=>$bucket,'metrics'=>json_encode($metrics,JSON_THROW_ON_ERROR)])===1;
                    if($new){$hour=intdiv($bucket,3600)*3600;$roll=DB::table('nodeaevor_node_rollups')->where('node_id',$id)->where('hour',$hour)->lockForUpdate()->first();$ratios=TelemetryPolicy::rollup(self::decode($roll->ratios??null),$metrics);DB::table('nodeaevor_node_rollups')->updateOrInsert(['node_id'=>$id,'hour'=>$hour],['samples'=>($roll->samples??0)+1,'ratios'=>json_encode($ratios,JSON_THROW_ON_ERROR),'series'=>json_encode(TelemetryPolicy::series(self::decode($roll->series??null),$metrics),JSON_THROW_ON_ERROR)]);}
                    $base=$sample;
                }
                if($ok&&($result['mode']??null)!=='fork'){$base=[];$metrics=[];}
                $window=intdiv($now,60)*60;
                $probeNew=DB::table('nodeaevor_probe_windows')->insertOrIgnore(['node_id'=>$id,'window'=>$window,'outcome'=>$result['outcome'],'latency'=>$result['latency']])===1;
                if($probeNew){$hour=intdiv($window,3600)*3600;$roll=DB::table('nodeaevor_node_rollups')->where('node_id',$id)->where('hour',$hour)->lockForUpdate()->first();$updates=['probe_count'=>($roll->probe_count??0)+1,'probe_ok'=>($roll->probe_ok??0)+($ok?1:0),'latency_count'=>($roll->latency_count??0)+($result['latency']!==null?1:0),'latency_sum'=>($roll->latency_sum??0)+($result['latency']??0)];if(!$roll)$updates+=['samples'=>0,'ratios'=>'{}'];DB::table('nodeaevor_node_rollups')->updateOrInsert(['node_id'=>$id,'hour'=>$hour],$updates);}
                $next=$now+($ok?60:min(\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled()?120:900,60*(2**min(4,$fail-1))));
                DB::table('nodeaevor_node_health')->updateOrInsert(['node_id'=>$id],['observed_at'=>$now,'next_poll'=>$next,'health'=>$health,'outcome'=>$result['outcome'],'failures'=>$fail,'successes'=>$good,'slow'=>$slow,'latency'=>$result['latency'],'mode'=>$ok?($result['mode']??null):($old->mode??null),'inventory'=>json_encode($inv,JSON_THROW_ON_ERROR),'sample'=>json_encode($base,JSON_THROW_ON_ERROR),'metrics'=>json_encode($metrics,JSON_THROW_ON_ERROR),'heartbeat'=>$ok?$now:($old->heartbeat??null),'binding'=>$binding]);
                app(\Pterodactyl\Services\NodeAevor\Stage14\Incidents::class)->observe($fresh,$binding,$result,$metrics,$new,$now);
                if($health!==($old->health??'unknown'))self::event($id,$now,'health',$health,['outcome'=>$result['outcome'],'latency_ms'=>$result['latency'],'consecutive_failures'=>$fail,'consecutive_successes'=>$good,'scope'=>'daemon_reachability','confidence'=>$health==='unreachable'?'repeated_probe':'observed']);
                if($new)foreach(['cpu','memory','filesystem'] as $k){$r=$metrics['ratios'][$k]??null;$p=$previousMetrics['ratios'][$k]??null;if(!$r||$r['total']<=0)continue;$value=100*$r['used']/$r['total'];$prev=$p&&$p['total']>0?100*$p['used']/$p['total']:null;$threshold=max(50,min(100,(float)config('nodeaevor.stage11.threshold_'.$k,90)));if(($value>=$threshold)!==($prev!==null&&$prev>=$threshold))self::event($id,$now,'threshold_'.$k,$value>=$threshold?'above':'below',['percent'=>$value,'threshold'=>$threshold,'sampled_at'=>$sample['sampled_at'],'scope'=>$sample['scope']]);}
            });
        }finally{$lock->release();}
    }
    private function prune():void {
        $now=time();foreach(['nodeaevor_node_samples'=>['sampled_at',max(1,min(30,(int)config('nodeaevor.stage11.raw_days',7)))],'nodeaevor_probe_windows'=>['window',max(1,min(30,(int)config('nodeaevor.stage11.raw_days',7)))],'nodeaevor_node_rollups'=>['hour',max(7,min(365,(int)config('nodeaevor.stage11.rollup_days',90)))],'nodeaevor_node_health_events'=>['observed_at',90]] as $table=>[$column,$days])DB::table($table)->where($column,'<',$now-$days*86400)->limit(5000)->delete();
        // Do not export deleted nodes; retain historical events until retention expires.
        DB::table('nodeaevor_node_health')->whereNotExists(fn($q)=>$q->selectRaw('1')->from('nodes')->whereColumn('nodes.id','nodeaevor_node_health.node_id'))->limit(1000)->delete();
    }
}
