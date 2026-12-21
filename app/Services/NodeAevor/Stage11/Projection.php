<?php
namespace Pterodactyl\Services\NodeAevor\Stage11;

final class Projection {
 public static function percent(?array $ratio):?float{return $ratio&&$ratio['total']>0?round(100*$ratio['used']/$ratio['total'],2):null;}
 public static function fleet(array $items):array { $out=[];foreach($items as $item){if(!$item['fresh'])continue;foreach(['memory','filesystem'] as $k){$r=$item['metrics']['ratios'][$k]??null;if(!$r||$r['total']<=0)continue;$x=$out[$k]??['used'=>0,'total'=>0,'nodes'=>0];$out[$k]=['used'=>$x['used']+$r['used'],'total'=>$x['total']+$r['total'],'nodes'=>$x['nodes']+1];}}return $out;}
 public static function exporterScope(?string $token,mixed $hash,mixed $ids):array {
  if(!is_string($token)||strlen($token)<32||strlen($token)>256||!is_string($hash)||!preg_match('/\A[a-f0-9]{64}\z/',$hash)||!hash_equals($hash,hash('sha256',$token))||!is_string($ids))return [];
  $parts=explode(',',$ids);if(count($parts)>25)return [];$out=[];foreach($parts as $id){if(!preg_match('/\A[1-9][0-9]{0,9}\z/',$id)||$id>4294967295)return [];$out[]=(int)$id;}return array_values(array_unique($out));
 }
 public static function prometheus(array $items):string {
  $lines=['# NodeAevor observations; absent metrics are unknown, not zero.'];
  foreach($items as $x){$id=(int)$x['id'];if($id<1)continue;$label='{node_id="'.$id.'"}';$lines[]='nodeaevor_telemetry_fresh'.$label.' '.($x['fresh']?1:0);if($x['observed_at'])$lines[]='nodeaevor_probe_timestamp_seconds'.$label.' '.$x['observed_at'];if($x['latency']!==null&&$x['probe_fresh'])$lines[]='nodeaevor_probe_latency_seconds'.$label.' '.($x['latency']/1000);if(!$x['fresh'])continue;
   foreach(['cpu','memory','swap','filesystem','root_filesystem'] as $k){$p=self::percent($x['metrics']['ratios'][$k]??null);if($p!==null)$lines[]='nodeaevor_'.$k.'_utilization_ratio'.$label.' '.($p/100);}
   foreach(['memory','swap','filesystem','root_filesystem'] as $k){$r=$x['metrics']['ratios'][$k]??null;if($r){$lines[]='nodeaevor_'.$k.'_used_bytes'.$label.' '.$r['used'];$lines[]='nodeaevor_'.$k.'_total_bytes'.$label.' '.$r['total'];}}
   foreach($x['metrics']['cpu']??[] as $name=>$v){if(preg_match('/\Acpu\d*\z/',$name))$lines[]='nodeaevor_cpu_core_utilization_ratio{node_id="'.$id.'",core="'.$name.'"} '.($v/100);}
   foreach(['disk_io','network'] as $group)foreach($x['metrics'][$group]??[] as $name=>$values){if(!preg_match('/\A[a-zA-Z0-9_.-]{1,32}\z/',$name))continue;foreach(['read_bytes_per_second','write_bytes_per_second','receive_bytes_per_second','transmit_bytes_per_second','speed_bps','receive_utilization_ratio','transmit_utilization_ratio'] as $metric){$v=$values[$metric]??null;if($v!==null)$lines[]='nodeaevor_'.$group.'_'.$metric.'{node_id="'.$id.'",device="'.$name.'"} '.$v;}}
   if(isset($x['metrics']['uptime_seconds']))$lines[]='nodeaevor_uptime_seconds'.$label.' '.$x['metrics']['uptime_seconds'];foreach($x['metrics']['load']??[] as $i=>$v){if($v!==null)$lines[]='nodeaevor_load{node_id="'.$id.'",window_minutes="'.[1,5,15][$i].'"} '.$v;}foreach($x['metrics']['temperatures_c']??[] as $i=>$v)$lines[]='nodeaevor_temperature_celsius{node_id="'.$id.'",sensor="'.$i.'"} '.$v;
  }return implode("\n",$lines)."\n";
 }
}
