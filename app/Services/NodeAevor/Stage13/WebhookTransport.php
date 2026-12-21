<?php
namespace Pterodactyl\Services\NodeAevor\Stage13;
final class WebhookTransport {
 public function send(string $url,string $channel,object $event,array $options=[],?string $editMessage=null):array {
  $endpoint=CommunicationPolicy::destination($url,$channel);
  if($editMessage!==null&&($channel!=='discord'||!preg_match('/\A[0-9]{15,22}\z/',$editMessage)))return ['code'=>400,'retry'=>null,'message'=>null];
  if(!function_exists('curl_init'))return ['code'=>400,'retry'=>null,'message'=>null];
  // Resolve once, reject every non-public response, and pin the selected IPv4 address to TLS host.
  $records=@dns_get_record($endpoint['host'],DNS_A|DNS_AAAA);$ips=[];
  foreach($records?:[] as $record){$ip=$record['ip']??$record['ipv6']??null;if(!$ip||!CommunicationPolicy::publicIp($ip))return ['code'=>400,'retry'=>null,'message'=>null];if(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4))$ips[]=$ip;}
  if(!$ips)return ['code'=>400,'retry'=>null,'message'=>null];
  $title=$event->title;$body=$event->body;
  if($channel==='discord'){$body=mb_strcut($body,0,4000,'UTF-8');$avatar=null;$base=parse_url((string)config('app.url'));if(($base['scheme']??null)==='https'&&!array_intersect(['user','pass','query','fragment'],array_keys($base?:[]))&&isset($base['host'])){$avatar=rtrim((string)config('app.url'),'/').'/nodeaevor/branding/mark-128.png';}$payload=CommunicationPolicy::discord($title,$body,$options,$event->severity,$avatar);if($editMessage!==null){$url.='/messages/'.$editMessage;$payload['content']='';$payload['allowed_mentions']=['parse'=>[],'users'=>[],'roles'=>[]];unset($payload['username'],$payload['avatar_url']);}else $url.='?wait=true';}
  else $payload=['event'=>hash('sha256',$event->event_key),'kind'=>$event->event_kind,'category'=>$event->category,'severity'=>$event->severity,'title'=>$title,'body'=>$body,'occurred_at'=>$event->created_at];
  $ch=curl_init($url);$response='';$retry=null;
  try{
   if(!$ch||!curl_setopt_array($ch,[CURLOPT_CUSTOMREQUEST=>$editMessage===null?'POST':'PATCH',CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR),CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_RESOLVE=>[$endpoint['host'].':443:'.$ips[0]],CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>10,CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$retry){if(preg_match('/\Aretry-after:\s*([0-9]+(?:\.[0-9]+)?)/i',$line,$m))$retry=(int)ceil(min(3600,(float)$m[1]));return strlen($line);},CURLOPT_WRITEFUNCTION=>function($ch,$data)use(&$response){if(strlen($response)+strlen($data)>65536)return 0;$response.=$data;return strlen($data);}]))return ['code'=>400,'retry'=>null,'message'=>null];
   $ok=curl_exec($ch);$code=$ok===false?0:(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$body=json_decode($response,true);$id=$channel==='discord'&&is_array($body)&&is_string($body['id']??null)&&preg_match('/\A[0-9]{15,22}\z/',$body['id'])?$body['id']:null;
   if($code===429&&$retry===null&&is_numeric($body['retry_after']??null))$retry=(int)ceil(min(3600,(float)$body['retry_after']));return ['code'=>$code,'retry'=>$retry,'message'=>$id];
  }finally{if($ch)curl_close($ch);}
 }
}
