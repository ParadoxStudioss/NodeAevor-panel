<?php
require __DIR__.'/../../app/Services/NodeAevor/Stage17/OfflineReceipt.php';
use Pterodactyl\Services\NodeAevor\Stage17\OfflineReceipt as R;
$key=str_repeat('a',64);$now=100000;$r=['schema'=>1,'purpose'=>'offline-progress-only','nonce'=>str_repeat('b',32),'server_uuid'=>'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa','plan_digest'=>str_repeat('c',64),'snapshot_sha256'=>str_repeat('d',64),'candidate_sha256'=>str_repeat('e',64),'phase'=>'candidate_ready_not_installed','observed'=>$now,'health'=>'unverified','live_dispatch'=>false];
$make=static function($r,$key){$b=json_encode($r,JSON_THROW_ON_ERROR);return json_encode(['body'=>base64_encode($b),'hmac_sha256'=>hash_hmac('sha256',$b,hex2bin($key))]);};
$n=0;$check=static function($ok)use(&$n){if(!$ok)throw new RuntimeException('failed');$n++;};
$check(R::decode($make($r,$key),$key,$now)===$r);
foreach(['live_dispatch'=>true,'health'=>'healthy','phase'=>'installed','observed'=>$now-901,'purpose'=>'live','nonce'=>'bad','server_uuid'=>'bad','snapshot_sha256'=>'bad','unexpected'=>'secret'] as $k=>$v){try{R::decode($make(array_replace($r,[$k=>$v]),$key),$key,$now);$check(false);}catch(InvalidArgumentException $e){$check(true);}}
try{R::decode($make($r,$key),str_repeat('b',64),$now);$check(false);}catch(InvalidArgumentException $e){$check(true);}
$check(R::transition('candidate_ready_not_installed','detached_activated_health_unknown'));$check(R::transition('detached_activated_health_unknown','detached_rolled_back'));$check(!R::transition('detached_rolled_back','detached_activated_health_unknown'));$check(!R::transition('detached_activated_health_unknown','candidate_ready_not_installed'));
$verified=array_replace($r,['health'=>'isolated_status_verified','phase'=>'detached_activated_health_unknown']);
$check(R::decode($make($verified,$key),$key,$now)===$verified);
try{R::decode($make(array_replace($r,['health'=>'isolated_status_verified']),$key),$key,$now);$check(false);}catch(InvalidArgumentException $e){$check(true);}
echo "$n offline receipt checks passed\n";
