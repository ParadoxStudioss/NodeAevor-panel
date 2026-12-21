<?php
namespace Pterodactyl\Services\NodeAevor\Stage15;

use Pterodactyl\Services\NodeAevor\Stage13\CommunicationPolicy;

/** No internal entity, event payload or metric is ever serialized by the public controller. */
final class StatusPolicy
{
    public const STATES=['operational','degraded','down','maintenance','unknown'];
    public const MAX_SERVICES=24;
    public const MAX_GAP=180;
    public const FRESH=300;
    public const CACHE_MAX=900;
    private static function fail(): never {throw new \InvalidArgumentException('Invalid status publication document.');}
    private static function keys(array $v,array $allowed):void {if(array_diff(array_keys($v),$allowed))self::fail();}
    private static function text(mixed $v,int $limit):string {
        if(!is_string($v))self::fail();$v=trim($v);
        // Plain reviewed text only; reject common accidental private identifiers and credentials.
        if($v===''||strlen($v)>$limit||!preg_match('//u',$v)||preg_match('~[\x00-\x1f\x7f<>]|\b(?:[0-9]{1,3}\.){3}[0-9]{1,3}\b|\b[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\b|(?:[0-9a-f]{0,4}:){2,}[0-9a-f]{0,4}|https?://|\b(?:token|password|secret|authorization)\s*[:=]|[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}~i',$v))self::fail();return $v;
    }
    private static function alias(mixed $v):string {if(!is_string($v)||!preg_match('/\A[a-z][a-z0-9-]{0,39}\z/D',$v))self::fail();return $v;}
    private static function rows(mixed $v,int $limit):array {if(!is_array($v)||!array_is_list($v)||count($v)>$limit)self::fail();foreach($v as $r)if(!is_array($r)||array_is_list($r))self::fail();return $v;}
    private static function flag(mixed $v):bool {if(!is_bool($v))self::fail();return $v;}
    private static function when(mixed $v,int $now):int {if(!is_string($v))self::fail();$t=CommunicationPolicy::date($v);if($t<$now-90*86400||$t>$now+90*86400)self::fail();return $t;}
    public static function support(mixed $v):?string {
        if($v===null||$v==='')return null;if(!is_string($v)||strlen($v)>200||!preg_match('~\Ahttps://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}(?:/[A-Za-z0-9/_-]*)?\z~D',$v))self::fail();return $v;
    }
    public static function document(array $v,int $now):array {
        self::keys($v,['enabled','title','description','accent','logo','support','groups','services','incidents','maintenance','subscriptions','history_days']);
        $days=$v['history_days']??90;if(!is_int($days)||$days<30||$days>90)self::fail();
        $logo=$v['logo']??'mark';if(!is_string($logo)||($logo!=='mark'&&!preg_match('/\A[0-9a-f]{64}\.png\z/D',$logo)))self::fail();
        $accent=$v['accent']??'#4273cf';if(!is_string($accent)||!preg_match('/\A#[0-9a-fA-F]{6}\z/D',$accent))self::fail();
        $groups=[];foreach(self::rows($v['groups']??[],12) as $r){self::keys($r,['alias','label']);$a=self::alias($r['alias']??null);if(isset($groups[$a]))self::fail();$groups[$a]=['alias'=>$a,'label'=>self::text($r['label']??null,80)];}
        $services=[];$nodes=[];foreach(self::rows($v['services']??[],self::MAX_SERVICES) as $r){self::keys($r,['alias','label','group','node']);$a=self::alias($r['alias']??null);$g=self::alias($r['group']??null);$n=$r['node']??null;if(!isset($groups[$g])||isset($services[$a])||!is_int($n)||$n<1||$n>4294967295||isset($nodes[$n]))self::fail();$nodes[$n]=true;$services[$a]=['alias'=>$a,'label'=>self::text($r['label']??null,80),'group'=>$g,'node'=>$n];}
        $incidents=[];$seen=[];foreach(self::rows($v['incidents']??[],50) as $r){self::keys($r,['alias','service','title','updates','opened','resolved','source']);$a=self::alias($r['alias']??null);$s=self::alias($r['service']??null);if(isset($seen[$a])||!isset($services[$s]))self::fail();$seen[$a]=true;$open=self::when($r['opened']??null,$now);$end=isset($r['resolved'])?self::when($r['resolved'],$now):null;if($open>$now||($end!==null&&($end<$open||$end>$now)))self::fail();$updates=[];$last=$open;foreach(self::rows($r['updates']??[],12) as $u){self::keys($u,['at','text']);$at=self::when($u['at']??null,$now);if($at<$last||$at>($end??$now))self::fail();$last=$at;$updates[]=['at'=>$at,'text'=>self::text($u['text']??null,600)];}$source=$r['source']??null;if($source!==null&&(!is_int($source)||$source<1))self::fail();$incidents[]=['alias'=>$a,'service'=>$s,'title'=>self::text($r['title']??null,120),'opened'=>$open,'resolved'=>$end,'updates'=>$updates,'source'=>$source];}
        $maintenance=[];$seen=[];foreach(self::rows($v['maintenance']??[],50) as $r){self::keys($r,['alias','service','title','starts','ends']);$a=self::alias($r['alias']??null);$s=self::alias($r['service']??null);if(isset($seen[$a])||!isset($services[$s]))self::fail();$seen[$a]=true;$start=self::when($r['starts']??null,$now);$end=self::when($r['ends']??null,$now);if($end<=$start||$end-$start>7*86400)self::fail();$maintenance[]=['alias'=>$a,'service'=>$s,'title'=>self::text($r['title']??null,120),'starts'=>$start,'ends'=>$end];}
        return ['enabled'=>self::flag($v['enabled']??false),'title'=>self::text($v['title']??'Service status',100),'description'=>self::text($v['description']??'Monitored service endpoint availability.',300),'accent'=>strtolower($accent),'logo'=>$logo,'support'=>self::support($v['support']??null),'subscriptions'=>self::flag($v['subscriptions']??false),'history_days'=>$days,'groups'=>array_values($groups),'services'=>array_values($services),'incidents'=>$incidents,'maintenance'=>$maintenance];
    }
    /** New publication identity after removal, reassignment, or disabling. No backfill of hidden history. */
    public static function bindings(array $doc,array $old,callable $new):array {
        $prior=[];if($old['enabled']??false)foreach($old['services']??[] as $r)$prior[$r['alias']]=$r;
        foreach($doc['services'] as &$r){$p=$prior[$r['alias']]??null;$r['key']=($doc['enabled']&&$p&&$p['node']===$r['node'])?$p['key']:$new();}unset($r);return $doc;
    }
    public static function health(?object $row,int $now,bool $binding):string {
        if(!$row||!$binding||(int)$row->observed_at>$now||$now-(int)$row->observed_at>self::FRESH)return 'unknown';
        return match($row->health){'reachable'=>$row->outcome==='ok'?'operational':'unknown','degraded'=>$row->outcome==='ok'?'degraded':'unknown','unreachable'=>$row->outcome==='error'?'down':'unknown','maintenance'=>'maintenance',default=>'unknown'};
    }
    public static function maintenance(array $doc,string $alias,int $at):bool {foreach($doc['maintenance'] as $m)if($m['service']===$alias&&$m['starts']<=$at&&$at<$m['ends'])return true;return false;}
    /** Only matching adjacent fresh observations establish elapsed availability; gaps and transitions are unknown. */
    public static function segments(int $from,int $to,string $before,string $after,array $windows=[]):array {
        if($from<0||$to<=$from||$to-$from>self::MAX_GAP||$before!==$after||!in_array($before,self::STATES,true)||$before==='unknown')return [];
        $cuts=[$from,$to];foreach($windows as $m){foreach([$m['starts'],$m['ends']] as $t)if($t>$from&&$t<$to)$cuts[]=$t;}for($d=(intdiv($from,86400)+1)*86400;$d<$to;$d+=86400)$cuts[]=$d;sort($cuts);$cuts=array_values(array_unique($cuts));$out=[];
        for($i=1;$i<count($cuts);$i++){$a=$cuts[$i-1];$b=$cuts[$i];$planned=false;foreach($windows as $m)if($m['starts']<=$a&&$a<$m['ends']){$planned=true;break;}$state=$planned?'maintenance':($before==='maintenance'?'unknown':$before);if($state!=='unknown')$out[]=['day'=>intdiv($a,86400)*86400,'state'=>$state,'seconds'=>$b-$a];}return $out;
    }
    public static function totals(array $counts,int $duration):array {
        $r=[];$remaining=max(0,$duration);foreach(['maintenance','down','degraded','operational'] as $s){$r[$s]=max(0,min($remaining,(int)($counts[$s]??0)));$remaining-=$r[$s];}$r['unknown']=$remaining;$observed=$r['operational']+$r['degraded']+$r['down'];$eligible=$duration-$r['maintenance'];$r['availability']=$observed?round(100*($r['operational']+$r['degraded'])/$observed,4):null;$r['coverage']=$eligible>0?round(100*$observed/$eligible,2):null;return $r;
    }
    public static function overall(array $states):string {foreach(['down','degraded','unknown','maintenance','operational'] as $s)if(in_array($s,$states,true))return $s;return 'unknown';}
    private static function fields(array $row,array $keys):array {return array_intersect_key($row,array_flip($keys));}
    public static function publicDocument(array $doc):array {
        return ['title'=>$doc['title'],'description'=>$doc['description'],'accent'=>$doc['accent'],'logo'=>isset($doc['logo'])&&is_string($doc['logo'])&&preg_match('/\A[0-9a-f]{64}\.png\z/D',$doc['logo'])?$doc['logo']:'mark','support'=>$doc['support'],'subscriptions'=>$doc['subscriptions'],'history_days'=>max(30,min(90,(int)($doc['history_days']??90))),'groups'=>array_map(fn($r)=>self::fields($r,['alias','label']),$doc['groups']),'services'=>array_map(fn($r)=>self::fields($r,['alias','label','group']),$doc['services']),'incidents'=>array_map(function($r){$v=self::fields($r,['alias','service','title','opened','resolved']);$v['updates']=array_map(fn($u)=>self::fields($u,['at','text']),$r['updates']);return $v;},$doc['incidents']),'maintenance'=>array_map(fn($r)=>self::fields($r,['alias','service','title','starts','ends']),$doc['maintenance'])];
    }
    private static function publicTotals(array $r):array {return self::fields($r,array_merge(self::STATES,['availability','coverage']));}
    /** Defense in depth: even an old snapshot with additive internal fields cannot expose them. */
    public static function publicSnapshot(array $snapshot,int $now):array {
        $safe=self::publicDocument($snapshot);$safe['updated_at']=$snapshot['updated_at'];
        foreach($snapshot['services'] as $i=>$row){$safe['services'][$i]+=self::fields($row,['state','measured_state','observed_at']);$safe['services'][$i]['history']=array_map(fn($d)=>['day'=>$d['day']]+self::publicTotals($d),$row['history']);$safe['services'][$i]['periods']=['30'=>self::publicTotals($row['periods'][30]),'90'=>self::publicTotals($row['periods'][90])];}
        $safe['incidents']=array_values(array_filter($safe['incidents'],fn($i)=>($i['resolved']??$now)>=$now-$safe['history_days']*86400));$safe['maintenance']=array_values(array_filter($safe['maintenance'],fn($m)=>$m['ends']>=$now-$safe['history_days']*86400));return $safe;
    }
    public static function freshness(?array $snapshot,int $now):?array {
        if(!$snapshot||!is_int($snapshot['updated_at']??null)||$snapshot['updated_at']>$now||$now-$snapshot['updated_at']>self::CACHE_MAX)return null;
        $snapshot=self::publicSnapshot($snapshot,$now);foreach($snapshot['services'] as &$s){$s['state']=$s['measured_state']??'unknown';unset($s['measured_state']);if(!is_int($s['observed_at']??null)||$s['observed_at']>$now||$now-$s['observed_at']>self::FRESH||!in_array($s['state'],['operational','degraded','down'],true))$s['state']='unknown';if(self::maintenance($snapshot,$s['alias'],$now))$s['state']='maintenance';}unset($s);
        // Once the projection is stale, no active maintenance countdown or healthy claim survives unqualified.
        $snapshot['state']=self::overall(array_column($snapshot['services'],'state'));$snapshot['stale']=$now-$snapshot['updated_at']>self::FRESH;$snapshot['served_at']=$now;return $snapshot;
    }
}
