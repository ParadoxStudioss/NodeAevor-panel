<?php
declare(strict_types=1);
require __DIR__.'/../../app/Services/NodeAevor/Stage17/PreparationPolicy.php';
use Pterodactyl\Services\NodeAevor\Stage17\PreparationPolicy as P;
$checks=0;
function ok($test,$label){global $checks;if(!$test)throw new RuntimeException($label);$checks++;}
function rejects($fn,$label){global $checks;try{$fn();}catch(InvalidArgumentException $e){$checks++;return;}throw new RuntimeException($label);}
$row=(object)['attempt'=>str_repeat('a',32),'plan_digest'=>str_repeat('b',64),'server_uuid'=>'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa','created_at'=>1000,'observed_at'=>null,'state'=>'dispatching','archive_sha256'=>null,'inventory_sha256'=>null,'archive_bytes'=>null];$identity=array_intersect_key((array)$row,array_flip(['attempt','plan_digest','server_uuid']));
$ack=$identity+['state'=>'preparing','live_installation'=>false];ok(P::project($ack,$row,1000,true)===['state'=>'preparing'],'ack projection');
rejects(fn()=>P::project(array_replace($ack,['live_installation'=>true]),$row,1000,true),'live claim accepted');
rejects(fn()=>P::project(array_replace($ack,['attempt'=>str_repeat('c',32)]),$row,1000,true),'wrong attempt');
rejects(fn()=>P::project(array_replace($ack,['plan_digest'=>str_repeat('c',64)]),$row,1000,true),'wrong plan');
rejects(fn()=>P::project(array_replace($ack,['server_uuid'=>'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb']),$row,1000,true),'wrong server');
$pending=$identity+['state'=>'preparing','observed_at'=>1000];ok(P::project($pending,$row,1000)['state']==='preparing','pending');
$done=$identity+['state'=>'snapshot_ready','observed_at'=>1050,'archive_sha256'=>str_repeat('c',64),'inventory_sha256'=>str_repeat('d',64),'archive_bytes'=>2048,'private_path'=>'must not project'];$out=P::project($done,$row,1050);ok(!isset($out['private_path'])&&$out['archive_bytes']===2048,'private projection');
foreach(['archive_sha256'=>'bad','inventory_sha256'=>'bad','archive_bytes'=>0,'observed_at'=>100000,'state'=>'installed'] as $k=>$v)rejects(fn()=>P::project(array_replace($done,[$k=>$v]),$row,1050),$k);
$finished=(object)array_replace((array)$row,$out);rejects(fn()=>P::project($pending,$finished,1100),'terminal regression');rejects(fn()=>P::project(array_replace($done,['archive_sha256'=>str_repeat('e',64)]),$finished,1100),'hash drift');ok(P::project($done,$finished,1100)===$out,'same receipt replay');
$abort=$identity+['state'=>'aborted','observed_at'=>1050];ok(P::project($abort,$row,1050)['state']==='aborted','abort');rejects(fn()=>P::project($abort+['archive_bytes'=>12],$row,1050),'aborted evidence');ok(!P::attempt('../bad')&&P::attempt(str_repeat('a',32)),'attempt syntax');echo "PASS: $checks preparation checks\n";
