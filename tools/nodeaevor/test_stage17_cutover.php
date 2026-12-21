<?php
declare(strict_types=1);
require __DIR__.'/../../app/Services/NodeAevor/Stage17/PreparationPolicy.php';
require __DIR__.'/../../app/Services/NodeAevor/Stage17/LiveCutoverPolicy.php';
use Pterodactyl\Services\NodeAevor\Stage17\LiveCutoverPolicy as P;
$n=0;
function ok($x,$label){global $n;if(!$x)throw new RuntimeException($label);$n++;}
function reject($f,$label){global $n;try{$f();}catch(InvalidArgumentException $e){$n++;return;}throw new RuntimeException($label);}
$key=str_repeat('a',64);$now=1000;
$a=['schema'=>1,'purpose'=>'live-cutover-stage-v1','server_uuid'=>'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa','issued'=>990,'expires'=>1200,'attempt'=>str_repeat('b',32),'preparation'=>str_repeat('c',32),'plan_digest'=>str_repeat('d',64),'before'=>str_repeat('e',64),'after'=>str_repeat('f',64)];
function signBody($a,$key){$b=json_encode($a,JSON_THROW_ON_ERROR);return json_encode(['body'=>base64_encode($b),'hmac_sha256'=>hash_hmac('sha256',$b,hex2bin($key))],JSON_THROW_ON_ERROR);}
ok(P::attestation(signBody($a,$key),$key,$now)===$a,'valid attestation');
reject(fn()=>P::attestation(signBody($a,$key),str_repeat('b',64),$now),'wrong signing key');
foreach(['expires'=>1000,'issued'=>1001,'attempt'=>'../x','server_uuid'=>'bad','after'=>$a['before'],'preparation'=>$a['attempt']] as $k=>$v)reject(fn()=>P::attestation(signBody(array_replace($a,[$k=>$v]),$key),$key,$now),$k);
$image='registry.example/java@sha256:'.str_repeat('a',64);
$c=['action'=>'content-install','current'=>['family'=>'paper','game'=>'1.21.1','image'=>$image],'target'=>['family'=>'paper','game'=>'1.21.1'],'runtime'=>['image'=>$image]];
ok(P::runtime($c)===['game'=>'1.21.1','image'=>$image],'same runtime');
foreach(['version-change','java-change','unknown'] as $action)reject(fn()=>P::runtime(array_replace($c,['action'=>$action])),'unsupported '.$action);
reject(fn()=>P::runtime(array_replace($c,['target'=>['family'=>'paper','game'=>'1.21.2']])),'version drift');
reject(fn()=>P::runtime(array_replace($c,['runtime'=>['image'=>'java:latest']])),'image drift');
$r=(object)($a+P::runtime($c)+['created_at'=>1000,'observed_at'=>null,'configuration_sha256'=>null,'state'=>'dispatching','daemon_phase'=>null]);
$b=array_intersect_key((array)$r,array_flip(['attempt','preparation','plan_digest','server_uuid','before','after','game','image']))+['phase'=>'healthy','fenced'=>true,'observed_at'=>1010,'configuration_sha256'=>str_repeat('a',64)];
$p=P::projection($b,$r,1010);ok($p['state']==='finalization_pending','fenced terminal');
$r=(object)array_replace((array)$r,$p);$done=P::projection(array_replace($b,['fenced'=>false]),$r,1011);ok($done['state']==='healthy','unfenced terminal');
foreach(['phase'=>'booting','configuration_sha256'=>str_repeat('b',64),'observed_at'=>1009,'server_uuid'=>'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb','attempt'=>str_repeat('a',32)] as $k=>$v)reject(fn()=>P::projection(array_replace($b,[$k=>$v]),$r,1011),'receipt '.$k);
$r=(object)array_replace((array)$r,$done);reject(fn()=>P::projection($b,$r,1011),'terminal refence');
echo "PASS: $n live cutover checks\n";
