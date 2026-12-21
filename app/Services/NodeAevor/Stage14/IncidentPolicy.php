<?php
namespace Pterodactyl\Services\NodeAevor\Stage14;

/** Deterministic observation-driven lifecycle. An unobserved gap is never counted as confirmation. */
final class IncidentPolicy
{
    public const DEFAULTS = [
        'reachability'=>[1,1,0,60,300,60], 'probe_degraded'=>[1,null,0,120,120,60], 'cpu'=>[85,95,80,300,120,300],
        'memory'=>[85,95,80,300,120,300], 'filesystem'=>[80,95,75,300,60,300],
        'temperature'=>[85,null,80,120,120,120], 'network'=>[90,null,85,300,120,300],
        'latency'=>[250,null,200,120,120,120], 'crash_loop'=>[3,null,0,0,120,300],
    ];
    public static function settings(string $metric,array $override=[]):array {
        if(!isset(self::DEFAULTS[$metric]))throw new \InvalidArgumentException('Unknown incident signal.');
        $p=array_combine(['warning','critical','clear','confirm','escalate','recover'],self::DEFAULTS[$metric])+['max_gap'=>150,'cooldown'=>60,'reminder'=>0];
        foreach($override as $k=>$v){if(!array_key_exists($k,$p)||($v===null&&$k!=='critical')||($v!==null&&(!is_numeric($v)||!is_finite((float)$v))))throw new \InvalidArgumentException('Invalid incident policy.');$p[$k]=$v===null?null:(float)$v;}
        $max=match($metric){'temperature'=>200,'latency'=>60000,'crash_loop'=>1000,'reachability','probe_degraded'=>1,default=>100};
        if($p['clear']<0||$p['warning']<=$p['clear']||$p['warning']>$max||($p['critical']!==null&&($p['critical']<$p['warning']||$p['critical']>$max)))throw new \InvalidArgumentException('Invalid thresholds.');
        foreach(['confirm','escalate','recover','max_gap','cooldown','reminder'] as $k){if($p[$k]<0||$p[$k]>86400||floor($p[$k])!=$p[$k])throw new \InvalidArgumentException('Invalid duration.');$p[$k]=(int)$p[$k];}
        if($p['max_gap']<60||$p['max_gap']>600||$p['recover']<60||($p['reminder']!==0&&$p['reminder']<3600))throw new \InvalidArgumentException('Unsafe incident timing.');return $p;
    }
    public static function advance(array $s,?float $value,int $at,array $p,bool $suppressed=false):array {
        $s+=['last'=>0,'warning_since'=>null,'critical_since'=>null,'clear_since'=>null,'active'=>false,'severity'=>null,'opened'=>null,'closed'=>null,'last_notice'=>null,'revision'=>0,'silence_until'=>0,'acknowledged'=>false,'flaps'=>0];
        if($at<=$s['last'])return [$s,null];
        $gap=$s['last']===0||$at-$s['last']>$p['max_gap'];$s['last']=$at;
        if($gap||$suppressed||$value===null||!is_finite($value)){$s['warning_since']=$s['critical_since']=$s['clear_since']=null;}
        if($suppressed||$value===null||!is_finite($value))return [$s,null];
        if($s['warning_since']!==null&&$value<$p['warning']&&!$s['active'])$s['flaps']=min(1000000,$s['flaps']+1);
        $s['warning_since']=$value>=$p['warning']?($s['warning_since']??$at):null;
        $s['critical_since']=$p['critical']!==null&&$value>=$p['critical']?($s['critical_since']??$at):null;
        $s['clear_since']=$value<=$p['clear']?($s['clear_since']??$at):null;
        $critical=$s['critical_since']!==null&&$at-$s['critical_since']>=$p['escalate'];
        $warning=$s['warning_since']!==null&&$at-$s['warning_since']>=$p['confirm'];
        $event=null;
        if(!$s['active']&&($critical||$warning)&&($s['closed']===null||$at-$s['closed']>=$p['cooldown'])){
            $s['active']=true;$s['severity']=$critical?'critical':'warning';$s['opened']=$at;$s['closed']=null;$s['acknowledged']=false;$s['silence_until']=0;$event='open';
        }elseif($s['active']&&$s['clear_since']!==null&&$at-$s['clear_since']>=$p['recover']){
            $s['active']=false;$s['closed']=$at;$s['severity']=null;$s['warning_since']=$s['critical_since']=null;$event='recovery';
        }elseif($s['active']&&$critical&&$s['severity']!=='critical'){$s['severity']='critical';$event='escalation';}
        elseif($s['active']&&$warning&&$p['reminder']>0&&!$s['acknowledged']&&$s['silence_until']<=$at&&$at-($s['last_notice']??$at)>=$p['reminder']){$event='reminder';}
        if($event!==null){$s['revision']++;$s['last_notice']=$at;}
        return [$s,$event];
    }
    /** Optional crash capability: absent or partial input must never become recovery evidence. */
    public static function crashSignals(mixed $v,int $now):?array {
        if(!is_array($v)||($v['capability']??null)!=='nodeaevor.crash.v1'||!is_int($v['observed_at']??null)||abs($now-$v['observed_at'])>90||!is_array($v['servers']??null)||!array_is_list($v['servers'])||count($v['servers'])>500)return null;
        $out=[];foreach($v['servers'] as $s){if(!is_array($s)||!is_string($s['uuid']??null)||!preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\z/',$s['uuid'])||!is_int($s['count']??null)||$s['count']<0||$s['count']>128||!is_bool($s['running']??null)||isset($out[$s['uuid']]))return null;$out[$s['uuid']]=['count'=>$s['count'],'running'=>$s['running']];}
        return ['observed_at'=>$v['observed_at'],'servers'=>$out];
    }
    public static function crashValue(array $signal):?float {return $signal['count']>0?(float)$signal['count']:($signal['running']?0.0:null);}
    public static function measurements(array $result,array $metrics,bool $fresh):array {
        $out=array_fill_keys(array_keys(self::DEFAULTS),null);$out['reachability']=match($result['outcome']??null){'ok'=>0.0,'error'=>1.0,default=>null};
        $out['probe_degraded']=match($result['outcome']??null){'ok'=>0.0,'probe_error'=>1.0,default=>null};
        if(($result['outcome']??null)!=='ok')return $out;
        if(is_numeric($result['latency']??null)&&is_finite((float)$result['latency'])&&$result['latency']>=0)$out['latency']=(float)$result['latency'];
        if(!$fresh)return $out;
        foreach(['cpu','memory','filesystem'] as $k){$r=$metrics['ratios'][$k]??null;if($r&&is_numeric($r['total'])&&$r['total']>0&&$r['used']>=0&&$r['used']<=$r['total'])$out[$k]=100*$r['used']/$r['total'];}
        $temps=array_filter($metrics['temperatures_c']??[],fn($v)=>is_numeric($v)&&is_finite((float)$v)&&$v>=-50&&$v<=200);if($temps)$out['temperature']=(float)max($temps);
        $links=[];foreach($metrics['network']??[] as $link)foreach(['receive_utilization_ratio','transmit_utilization_ratio'] as $k){$v=$link[$k]??null;if(is_numeric($v)&&is_finite((float)$v)&&$v>=0&&$v<=1)$links[]=100*$v;}if($links)$out['network']=(float)max($links);
        return $out;
    }
}
