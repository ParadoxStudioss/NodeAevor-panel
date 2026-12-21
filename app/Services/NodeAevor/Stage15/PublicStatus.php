<?php
namespace Pterodactyl\Services\NodeAevor\Stage15;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Node;
use Pterodactyl\Services\NodeAevor\Stage11\Monitor;
use Pterodactyl\Services\NodeAevor\Stage13\Communications;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class PublicStatus
{
    public const PUB='nodeaevor_status_publication', SNAP='nodeaevor_status_snapshot', OBS='nodeaevor_status_observations', DAYS='nodeaevor_status_days', AUDIT='nodeaevor_status_audit';
    public static function enabled():bool{return (bool)config('nodeaevor.stage15.enabled',false);}
    public static function decode(?string $v):array{return $v?json_decode($v,true,64,JSON_THROW_ON_ERROR):[];}
    public static function encode(array $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
    public function change(int $actor,int $revision,string $op,?array $input,bool $notify=false):void {
        DB::transaction(function()use($actor,$revision,$op,$input,$notify){
            DB::table('nodeaevor_ownership')->where('id',1)->lockForUpdate()->first();abort_unless(Communications::currentOwner($actor),403);
            $p=DB::table(self::PUB)->where('id',1)->lockForUpdate()->first();if(!$p||(int)$p->revision!==$revision)throw new ConflictHttpException('Publication changed; reload and review.');
            $next=$revision+1;$now=time();$updates=['revision'=>$next];$digest=hash('sha256','disabled');
            if($op==='draft'||$op==='publish'){
                $doc=StatusPolicy::document($input??[],$now);if($doc['logo']!=='mark')\Pterodactyl\Services\NodeAevor\Stage09\BrandDocument::normalize(['logo_dark'=>$doc['logo']],public_path('nodeaevor/brand-assets'));$ids=array_column($doc['services'],'node');
                if(count($ids)!==DB::table('nodes')->whereIn('id',$ids)->count())throw new \InvalidArgumentException('A selected node no longer exists.');
                // Optional Stage 14 evidence is private; never import its title, metric, reason, notes or identifier.
                $byAlias=array_column($doc['services'],'node','alias');foreach($doc['incidents'] as $incident){if($incident['source']===null)continue;$source=DB::table('nodeaevor_incidents')->where('id',$incident['source'])->where('node_id',$byAlias[$incident['service']])->where('server_id',0)->first(['opened','closed','resolution']);if(!$source||(int)$source->opened!==$incident['opened']||($incident['resolved']!==null&&($source->resolution!=='observed_recovery'||(int)$source->closed!==$incident['resolved'])))throw new \InvalidArgumentException('Public incident evidence does not match the selected service or confirmed recovery.');}
                $updates['draft']=self::encode($input??[]);$digest=hash('sha256',$updates['draft']);
                if($op==='publish'){
                    $old=self::decode($p->published);$doc=StatusPolicy::bindings($doc,$old,fn()=>bin2hex(random_bytes(16)));
                    $prior=array_column($old['services']??[],'since','key');foreach($doc['services'] as &$s){$s['since']=$prior[$s['key']]??$now;$s['revision_since']=$now;}unset($s);
                    $updates+=['published'=>self::encode($doc),'published_revision'=>$next,'published_at'=>$now,'enabled'=>$doc['enabled'],'subscriptions'=>$doc['enabled']&&$doc['subscriptions'],'notify_revision'=>$notify&&$doc['enabled']&&$doc['subscriptions']?$next:0];
                }
            }elseif($op==='unpublish'){$updates+=['published'=>null,'published_revision'=>$next,'published_at'=>$now,'enabled'=>false,'subscriptions'=>false,'notify_revision'=>0];}else throw new \InvalidArgumentException('Invalid publication operation.');
            if($op!=='draft'){DB::table(self::SNAP)->where('id',1)->delete();DB::table(self::OBS)->delete();} // atomic invalidation; no previous revision is served
            DB::table(self::PUB)->where('id',1)->update($updates);if($op!=='draft'&&!$updates['subscriptions'])DB::table(Subscriptions::TABLE)->where('state','pending')->delete();DB::table(self::AUDIT)->insert(['actor'=>$actor,'revision'=>$next,'operation'=>$op,'digest'=>$digest,'created_at'=>$now]);
        });
    }
    public static function preview(array $doc,int $now):array {
        $safe=StatusPolicy::publicDocument($doc);foreach($safe['services'] as &$s){$s+=['state'=>'unknown','observed_at'=>null,'history'=>[],'periods'=>[]];}unset($s);
        return $safe+['updated_at'=>$now,'served_at'=>$now,'state'=>'unknown','stale'=>false];
    }
    /** Single joined read of the current publication generation. No stale fallback after revocation or database failure. */
    public function read(int $now):?array {
        if(!self::enabled())return null;
        $r=DB::table(self::PUB.' as p')->join(self::SNAP.' as s',function($j){$j->on('p.id','=','s.id')->on('p.published_revision','=','s.revision');})->where('p.id',1)->where('p.enabled',true)->first(['s.payload','s.generated_at']);
        if(!$r)return null;$payload=self::decode($r->payload);if(($payload['updated_at']??null)!==(int)$r->generated_at)return null;
        if(!Monitor::enabled())foreach($payload['services'] as &$service){$service['measured_state']='unknown';}unset($service);return StatusPolicy::freshness($payload,$now);
    }
    public function tick():void {
        if(!self::enabled())return;$now=time();
        DB::transaction(function()use($now){
            $p=DB::table(self::PUB)->where('id',1)->lockForUpdate()->first();if(!$p||!$p->enabled||!$p->published)return;
            $doc=self::decode($p->published);$safe=StatusPolicy::publicDocument($doc);$today=intdiv($now,86400)*86400;$start=$today-89*86400;
            // Fixed fleet size; only published identities are sampled. No internal payload enters the snapshot.
            foreach($doc['services'] as $i=>$s){
                $key=$s['key'];$node=Monitor::enabled()?Node::query()->find($s['node']):null;
                $health=$node?DB::table('nodeaevor_node_health')->where('node_id',$node->id)->first(['binding','observed_at','health','outcome']):null;
                $binding=$node&&$health&&hash_equals(Monitor::binding($node),$health->binding);$state=StatusPolicy::health($health,$now,(bool)$binding);
                $at=$binding&&(int)$health->observed_at>=(int)$s['since']&&(int)$health->observed_at<=$now?(int)$health->observed_at:null;if($at===null)$state='unknown';
                $windows=array_values(array_filter($doc['maintenance'],fn($m)=>$m['service']===$s['alias']));
                $old=DB::table(self::OBS)->where('service_key',$key)->first();if(!$binding&&$old){DB::table(self::OBS)->where('service_key',$key)->delete();$old=null;}
                if($at!==null&&$at>=(int)($s['revision_since']??$s['since'])&&(!$old||$at>(int)$old->observed_at)){
                    if($old&&hash_equals($old->binding,$health->binding))foreach(StatusPolicy::segments((int)$old->observed_at,$at,$old->state,$state,$windows) as $segment){
                        $d=['service_key'=>$key,'day'=>$segment['day']];DB::table(self::DAYS)->insertOrIgnore($d);DB::table(self::DAYS)->where($d)->increment($segment['state'],$segment['seconds']);
                    }
                    DB::table(self::OBS)->updateOrInsert(['service_key'=>$key],['observed_at'=>$at,'state'=>$state,'binding'=>$health->binding]);
                }
                $days=DB::table(self::DAYS)->where('service_key',$key)->whereBetween('day',[$start,$today])->orderBy('day')->get()->keyBy('day');$history=[];$sums=[30=>[],90=>[]];$durations=[30=>0,90=>0];
                for($day=$start;$day<=$today;$day+=86400){$duration=min(86400,max(0,$now-$day));$counts=(array)($days->get($day)??[]);$totals=StatusPolicy::totals($counts,$duration);$history[]=['day'=>gmdate('Y-m-d',$day)]+$totals;
                    foreach([30,90] as $n)if($day>=$today-($n-1)*86400){$durations[$n]+=$duration;foreach(StatusPolicy::STATES as $st)$sums[$n][$st]=($sums[$n][$st]??0)+$totals[$st];}
                }
                $publicState=$state;if(StatusPolicy::maintenance($doc,$s['alias'],$now))$publicState='maintenance';elseif($state==='maintenance')$publicState='unknown';
                $safe['services'][$i]+=['state'=>$publicState,'measured_state'=>$state,'observed_at'=>$at,'history'=>$history,'periods'=>['30'=>StatusPolicy::totals($sums[30],$durations[30]),'90'=>StatusPolicy::totals($sums[90],$durations[90])]];
            }
            $safe['updated_at']=$now;$safe['state']=StatusPolicy::overall(array_column($safe['services'],'state'));
            DB::table(self::SNAP)->updateOrInsert(['id'=>1],['revision'=>$p->published_revision,'payload'=>self::encode($safe),'generated_at'=>$now]);
        });
    }
    public function prune():void {
        if(!self::enabled())return;DB::transaction(function(){
            $p=DB::table(self::PUB)->where('id',1)->lockForUpdate()->first();$keys=array_column(self::decode($p->published??null)['services']??[],'key');
            DB::table(self::DAYS)->where('day','<',time()-91*86400)->limit(5000)->delete();
            foreach([self::DAYS,self::OBS] as $table){$q=DB::table($table);if($keys)$q->whereNotIn('service_key',$keys);$q->limit(5000)->delete();}
        });
    }
}
