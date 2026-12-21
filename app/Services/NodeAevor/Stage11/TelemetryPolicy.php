<?php
namespace Pterodactyl\Services\NodeAevor\Stage11;

/** Strict, bounded projection of daemon input. Missing counters never become zero. */
final class TelemetryPolicy
{
    public static function number(mixed $v, float $max=9.0e18): int|float|null {return (is_int($v)||is_float($v))&&is_finite((float)$v)&&$v>=0&&$v<=$max?$v:null;}
    private static function label(mixed $v):?string{return is_string($v)&&strlen($v)<=160&&!preg_match('/[\x00-\x1f\x7f]/',$v)?$v:null;}
    public static function inventory(array $v,bool $stock):array {
        $s=$stock?($v['system']??[]):$v;$d=$stock?($v['docker']??[]):$v;$c=$stock?($d['containers']??[]):$v;
        if(!is_array($s)||!is_array($d)||!is_array($c))return [];
        return ['version'=>self::label($v['version']??null),'architecture'=>self::label($s['architecture']??null),'os'=>self::label($s['os']??null),'kernel'=>self::label($s[$stock?'kernel_version':'kernel']??null),'logical_cpus'=>self::number($s[$stock?'cpu_threads':'logical_cpus']??null,65536),'memory_bytes'=>self::number($s['memory_bytes']??null),'docker_available'=>$stock?(is_string($d['version']??null)?true:null):(is_bool($v['docker_available']??null)?$v['docker_available']:null),'docker_version'=>self::label($d[$stock?'version':'docker_version']??null),'containers_total'=>self::number($c[$stock?'total':'containers_total']??null,1000000),'containers_running'=>self::number($c[$stock?'running':'containers_running']??null,1000000)];
    }
    private static function counters(mixed $rows,array $keys):array{
        $out=[];if(!is_array($rows)||count($rows)>256)return $out;
        foreach($rows as $name=>$row){if(!is_string($name)||!preg_match('/\A[a-zA-Z0-9_.-]{1,32}\z/',$name)||!is_array($row))continue;$p=[];foreach($keys as $k){$p[$k]=self::number($row[$k]??null);} $out[$name]=$p;}return $out;
    }
    private static function space(mixed $v):?array{if(!is_array($v))return null;$t=self::number($v['total_bytes']??null);$a=self::number($v['available_bytes']??null);return $t!==null&&$a!==null&&$a<=$t?['total_bytes'=>$t,'available_bytes'=>$a]:null;}
    public static function sample(array $v,int $now):?array {
        if(($v['version']??null)!==1||($v['scope']??null)!=='wings_os_view'||!is_string($v['boot']??null)||!preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/',$v['boot'])||!is_int($v['sampled_at']??null)||abs($now-$v['sampled_at'])>120)return null;
        $cpu=self::counters($v['cpu']??null,['total','busy']);foreach($cpu as $k=>$c){if(!preg_match('/\Acpu\d*\z/',$k)||$c['total']===null||$c['busy']===null||$c['busy']>$c['total'])unset($cpu[$k]);}
        $load=[];if(is_array($v['load']??null)&&count($v['load'])===3)foreach($v['load'] as $x)$load[]=self::number($x,1000000);
        $temp=[];if(is_array($v['temperatures_c']??null)&&count($v['temperatures_c'])<=32)foreach($v['temperatures_c'] as $x)if((is_float($x)||is_int($x))&&is_finite((float)$x)&&$x>=-50&&$x<=200)$temp[]=$x;
        return ['boot'=>$v['boot'],'sampled_at'=>$v['sampled_at'],'scope'=>'wings_os_view','uptime_seconds'=>self::number($v['uptime_seconds']??null),'cpu'=>$cpu,'cpu_model'=>self::label($v['cpu_model']??null),'kernel'=>self::label($v['kernel']??null),'memory'=>self::space($v['memory']??null),'swap'=>self::space($v['swap']??null),'filesystem'=>self::space($v['filesystem']??null),'root_filesystem'=>self::space($v['root_filesystem']??null),'disk_io'=>self::counters($v['disk_io']??null,['read_bytes','write_bytes']),'network'=>self::counters($v['network']??null,['receive_bytes','transmit_bytes','speed_bps']),'load'=>$load,'temperatures_c'=>$temp];
    }
    public static function delta(mixed $a,mixed $b):?float{return $a!==null&&$b!==null&&$b>=$a?(float)($b-$a):null;}
    public static function metrics(array $s,?array $p):array {
        $out=['cpu'=>[],'disk_io'=>[],'network'=>[],'ratios'=>[],'uptime_seconds'=>$s['uptime_seconds'],'load'=>$s['load'],'temperatures_c'=>$s['temperatures_c'],'window_seconds'=>null,'sampled_at'=>$s['sampled_at'],'scope'=>$s['scope']];
        foreach(['memory','swap','filesystem','root_filesystem'] as $k){$x=$s[$k];if($x&&$x['total_bytes']>0)$out['ratios'][$k]=['used'=>$x['total_bytes']-$x['available_bytes'],'total'=>$x['total_bytes']];}
        $dt=$p&&$s['boot']===$p['boot']&&$s['uptime_seconds']!==null&&$p['uptime_seconds']!==null?$s['uptime_seconds']-$p['uptime_seconds']:0;
        if($dt<1||$dt>900||$s['sampled_at']<=($p['sampled_at']??0))return $out; $out['window_seconds']=$dt;
        foreach($s['cpu'] as $k=>$c){$prev=$p['cpu'][$k]??[];$t=self::delta($prev['total']??null,$c['total']);$b=self::delta($prev['busy']??null,$c['busy']);if($t!==null&&$t>0&&$b!==null&&$b<=$t){$out['cpu'][$k]=100*$b/$t;if($k==='cpu')$out['ratios']['cpu']=['used'=>$b,'total'=>$t];}}
        foreach(['disk_io'=>['read_bytes','write_bytes'],'network'=>['receive_bytes','transmit_bytes']] as $group=>$keys){foreach($s[$group] as $k=>$c){$prev=$p[$group][$k]??[];$v=[];foreach($keys as $key){$d=self::delta($prev[$key]??null,$c[$key]);$rate=$d===null?null:$d/$dt;$v[$key.'_per_second']=$rate!==null&&$rate<=1.0e12?$rate:null;}if($group==='network'){$v['speed_bps']=$c['speed_bps'];foreach(['receive','transmit'] as $dir){$r=$v[$dir.'_bytes_per_second'];$v[$dir.'_utilization_ratio']=$r!==null&&$c['speed_bps']>0&&$c['speed_bps']===($prev['speed_bps']??null)&&8*$r<=$c['speed_bps']?8*$r/$c['speed_bps']:null;}}$out[$group][$k]=$v;}}
        return $out;
    }
    public static function health(string $outcome,int $fail,int $good,int $slow,bool $maintenance,int $threshold=3):string {
        if($maintenance)return 'maintenance';if(in_array($outcome,['auth','configuration'],true))return 'configuration';if($outcome==='probe_error')return $fail>=$threshold?'degraded':'suspect';if($outcome==='ok'){if($slow>=$threshold)return 'degraded';return $good>=2?'reachable':'recovering';}return $fail>=$threshold?'unreachable':'suspect';
    }
    public static function visibleHealth(?array $state,int $now,bool $maintenance,int $stale=300):string {if($maintenance)return 'maintenance';if(!$state)return 'unknown';return $now-(int)$state['observed_at']>$stale?'stale':$state['health'];}
    public static function score(array $metrics,?float $latency):array {
        $f=[];foreach(['cpu','memory','filesystem'] as $k){$r=$metrics['ratios'][$k]??null;if($r&&$r['total']>0)$f[$k]=max(0,min(100,100- max(0,100*$r['used']/$r['total']-70)*100/30));}if($latency!==null)$f['latency']=max(0,min(100,100-max(0,$latency-250)/20));return ['score'=>count($f)>=3?round(array_sum($f)/count($f)):null,'factors'=>$f,'coverage'=>count($f)/4];
    }
    public static function rollup(array $old,array $metrics):array {foreach($metrics['ratios']??[] as $k=>$r){if($r['total']<=0)continue;$x=$old[$k]??['used'=>0,'total'=>0,'count'=>0];$old[$k]=['used'=>$x['used']+$r['used'],'total'=>$x['total']+$r['total'],'count'=>$x['count']+1];}return $old;}
    /** Bounded hourly means: rates and per-core CPU are weighted by comparable counter-window seconds. */
    public static function series(array $old,array $metrics):array {
        $dt=$metrics['window_seconds']??null;
        $add=function(string $key,mixed $v,float $weight)use(&$old){if(!is_numeric($v)||!is_finite((float)$v)||$weight<=0||(!isset($old[$key])&&count($old)>=1600))return;$r=$old[$key]??['sum'=>0,'weight'=>0,'count'=>0];$old[$key]=['sum'=>$r['sum']+$v*$weight,'weight'=>$r['weight']+$weight,'count'=>$r['count']+1];};
        if($dt){foreach($metrics['cpu']??[] as $name=>$v)$add('cpu:'.$name,$v,$dt);foreach(['disk_io','network'] as $group)foreach($metrics[$group]??[] as $name=>$values)foreach($values as $key=>$v)$add($group.':'.$name.':'.$key,$v,$dt);}
        foreach($metrics['load']??[] as $i=>$v)$add('load:'.$i,$v,1);foreach($metrics['temperatures_c']??[] as $i=>$v)$add('temperature:'.$i,$v,1);return $old;
    }
    public static function trend(array $points,string $key):?array { // hourly capacity trend; avoid extrapolation on sparse / changing capacities
        if(count($points)<6)return null;$last=null;$first=null;$n=0;foreach($points as $p){$r=$p['ratios'][$key]??null;if(!$r||$r['count']<15||$r['total']<=0)return null;$v=$r['used']/$r['total'];$cap=$r['total']/$r['count'];if($last&&($p['hour']-$last['hour']!==3600||abs($cap/$last['cap']-1)>0.01))return null;$last=['hour'=>$p['hour'],'v'=>$v,'cap'=>$cap];$first??=$last;$n++;} $slope=($last['v']-$first['v'])/($n-1);return ['percentage_points_per_hour'=>round(100*$slope,3),'hours_to_90_percent'=>$slope>0&&$last['v']<.9?round((.9-$last['v'])/$slope,1):null,'hours'=>$n];
    }
}
