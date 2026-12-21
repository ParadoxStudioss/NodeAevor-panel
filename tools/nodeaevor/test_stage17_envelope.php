<?php
require __DIR__.'/../../app/Services/NodeAevor/Stage17/OfflineEnvelope.php';
use Pterodactyl\Services\NodeAevor\Stage17\OfflineEnvelope;
function check($ok){if(!$ok)throw new RuntimeException('check failed');}
$key=str_repeat('a',64);$hash=str_repeat('b',64);$uuid='aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';$now=1000;$contract=['schema'=>1,'expires'=>1200,'plan_digest'=>$hash];
$e=OfflineEnvelope::issue($contract,$uuid,$hash,$key,$now);$raw=base64_decode($e['body'],true);$body=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
check(hash_equals(hash_hmac('sha256',$raw,hex2bin($key)),$e['hmac_sha256']));check($body['purpose']==='offline-candidate-only');check($body['expires']===1200);check($body['contract']===$contract);check($body['snapshot_sha256']===$hash);check($body['server_uuid']===$uuid);check($body['nonce']!==json_decode(base64_decode(OfflineEnvelope::issue($contract,$uuid,$hash,$key,$now)['body']),true)['nonce']);
foreach([[$contract,'invalid',$hash,$key,$now],[$contract,$uuid,'invalid',$key,$now],[$contract,$uuid,$hash,'invalid',$now],[$contract,$uuid,$hash,$key,1200]] as $args){try{OfflineEnvelope::issue(...$args);throw new RuntimeException('expected rejection');}catch(InvalidArgumentException $expected){}}
echo "11 offline envelope checks passed\n";
