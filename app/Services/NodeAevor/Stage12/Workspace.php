<?php
namespace Pterodactyl\Services\NodeAevor\Stage12;

/** Presentation-only calculations; callers must supply already-authorized projections. */
final class Workspace
{
    public const HEALTH = ['reachable','recovering','degraded','suspect','unreachable','maintenance','configuration','stale','unknown'];
    public const MAX_NODES = 1000;
    public const RANGES = [6,24,168,720];
    public static function number(mixed $v): ?float { return (is_int($v)||is_float($v)) && is_finite((float)$v) && $v>=0 ? (float)$v : null; }
    public static function ratio(?array $r): ?float {
        $used=self::number($r['used']??null);$total=self::number($r['total']??null);
        return $used!==null&&$total!==null&&$total>0&&$used<=$total?round(100*$used/$total,2):null;
    }
    public static function current(array $item,string $metric):?float {
        if($metric==='latency')return !empty($item['probe_fresh'])&&($item['outcome']??null)==='ok'?self::number($item['latency']??null):null;
        return !empty($item['fresh'])?self::ratio($item['metrics']['ratios'][$metric]??null):null;
    }
    public static function health(array $item):string {return in_array($item['health']??null,self::HEALTH,true)?$item['health']:'unknown';}
    public static function fleet(array $items):array {
        $out=['nodes'=>0,'fresh'=>0,'health'=>array_fill_keys(self::HEALTH,0),'configured_memory'=>0,'configured_disk'=>0,'ratios'=>[],'locations'=>[]];$seen=[];
        foreach($items as $item){$id=(int)$item['id'];if(isset($seen[$id]))continue;$seen[$id]=true;$out['nodes']++;$out['health'][self::health($item)]++;$loc=(int)$item['location_id'];$out['locations'][$loc]=($out['locations'][$loc]??0)+1;
            foreach(['configured_memory','configured_disk'] as $k)$out[$k]+=max(0,(int)($item[$k]??0));
            if(empty($item['fresh']))continue;$out['fresh']++;
            foreach(['memory','filesystem','cpu'] as $k){$r=$item['metrics']['ratios'][$k]??null;if(self::ratio($r)===null)continue;$x=$out['ratios'][$k]??['used'=>0,'total'=>0,'nodes'=>0];$out['ratios'][$k]=['used'=>$x['used']+$r['used'],'total'=>$x['total']+$r['total'],'nodes'=>$x['nodes']+1];}
        }return $out;
    }
    public static function sort(array $items,string $key,string $direction):array {
        $get=static fn($x)=>match($key){'name'=>strtolower($x['name']),'location'=>$x['location_id'],'health'=>self::health($x),'cpu','memory','filesystem','latency'=>self::current($x,$key),default=>$x['id']};
        usort($items,static function($a,$b)use($get,$direction){$x=$get($a);$y=$get($b);if($x===null||$y===null)return ($x===null)<=>($y===null)?:($a['id']<=>$b['id']);$cmp=is_string($x)&&is_string($y)?strcmp($x,$y):($x<=>$y);return ($direction==='desc'?-$cmp:$cmp)?:($a['id']<=>$b['id']);});return $items;
    }
    /** Weighted rollup with explicit missing buckets. A gap is never interpolated. */
    public static function chart(array $rows,int $end,int $hours,string $metric):array {
        if(!in_array($hours,self::RANGES,true)||$end%3600!==0||!self::metricAllowed($metric))throw new \InvalidArgumentException('Invalid chart range or metric.');
        $by=[];foreach($rows as $row){$h=(int)$row['hour'];if($h%3600===0)$by[$h]=$row;}
        $step=(int)ceil($hours/180);$start=$end-($hours-1)*3600;$out=[];
        for($i=0;$i<$hours;$i+=$step){$sum=0.;$weight=0.;$valid=0;$count=min($step,$hours-$i);
            for($j=0;$j<$count;$j++){$row=$by[$start+($i+$j)*3600]??null;if(!$row)continue;
                if($metric==='latency'){$w=self::number($row['latency_count']??null);$v=self::number($row['latency_sum']??null);}
                elseif(in_array($metric,['cpu','memory','swap','filesystem'],true)){$r=$row['ratios'][$metric]??null;$w=self::number($r['total']??null);$v=self::ratio($r)!==null?100*$r['used']:null;}
                else{$r=$row['series'][$metric]??null;$w=self::number($r['weight']??null);$v=self::number($r['sum']??null);}
                if($w===null||$w<=0||$v===null)continue;$sum+=$v;$weight+=$w;$valid++;
            }$out[]=['t'=>$start+$i*3600,'end'=>$start+($i+$count-1)*3600,'v'=>$valid===$count&&$weight>0?round($sum/$weight,3):null,'covered'=>$valid,'expected'=>$count];
        }return $out;
    }
    /** Recent raw minute windows. Ambiguous duplicate boot buckets are gaps. */
    public static function minuteChart(array $rows,int $end,string $metric):array {
        if($end%60!==0||!in_array($metric,['cpu','memory','filesystem'],true))throw new \InvalidArgumentException('Invalid minute chart.');
        $by=[];foreach($rows as $row){$t=(int)$row['sampled_at'];if($t%60!==0||$t<$end-59*60||$t>$end)continue;if(array_key_exists($t,$by)){$by[$t]=null;continue;}$by[$t]=self::ratio($row['metrics']['ratios'][$metric]??null);}
        $out=[];for($t=$end-59*60;$t<=$end;$t+=60){$v=$by[$t]??null;$out[]=['t'=>$t,'end'=>$t,'v'=>$v,'covered'=>$v===null?0:1,'expected'=>1];}return $out;
    }
    public static function metricAllowed(string $key):bool{return in_array($key,['cpu','memory','swap','filesystem','latency'],true)||preg_match('/\A(?:disk_io:[A-Za-z0-9_.-]{1,32}:(?:read|write)_bytes_per_second|network:[A-Za-z0-9_.-]{1,32}:(?:receive|transmit)_bytes_per_second)\z/',$key)===1;}
    public static function metricOptions(array $rows):array {
        $out=[];foreach(array_reverse($rows) as $row){foreach(array_keys($row['series']??[]) as $key){if(!str_contains($key,':')||!self::metricAllowed($key))continue;$out[$key]=$key;if(count($out)>=64){ksort($out);return $out;}}}ksort($out);return $out;
    }
    public static function label(string $key):string{return match($key){'cpu'=>'CPU utilization','memory'=>'RAM utilization','swap'=>'Swap utilization','filesystem'=>'Data filesystem utilization','latency'=>'Probe latency',default=>str_replace([':', '_'],[' · ',' '],$key)};}
    public static function unit(string $key):string{return $key==='latency'?'ms':(str_contains($key,':')?'B/s':'%');}
}
