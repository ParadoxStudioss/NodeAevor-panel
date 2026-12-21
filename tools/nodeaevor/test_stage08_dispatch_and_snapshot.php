<?php
declare(strict_types=1);
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowDefinition;
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowDispatchPolicy as P;
use Pterodactyl\Services\NodeAevor\Stage08\DatabaseSnapshotFormat as S;
foreach(['WorkflowDefinition','WorkflowDispatchPolicy','DatabaseSnapshotFormat'] as $name){require __DIR__.'/../../app/Services/NodeAevor/Stage08/'.$name.'.php';}
$count=0;
function check(bool $valid):void{global $count;if(!$valid){throw new RuntimeException('check failed #'.($count+1));}$count++;}
function reject(callable $fn):void{try{$fn();}catch(Throwable){check(true);return;}check(false);}
$server='11111111-1111-1111-1111-111111111111';
foreach(['command'=>'control.console','power'=>'control.start','backup'=>'backup.create','condition'=>'websocket.connect'] as $kind=>$permission){$node=['kind'=>$kind,'config'=>['signal'=>'start']];check(P::permission($node)===$permission);}
check(P::permission(['kind'=>'http'])===null);
foreach(['offline','starting','running','stopping',null,'unknown'] as $state){check(P::condition(['value'=>'running','operator'=>'eq'],$state)===($state==='running'?'true':(in_array($state,['offline','starting','stopping'],true)?'false':'unknown')));}
check(P::condition(['value'=>'running','operator'=>'neq'],'offline')==='true');
check(P::backupOutcome(null)==='unknown');check(P::backupOutcome(['completed_at'=>null])===null);check(P::backupOutcome(['completed_at'=>1,'successful'=>false])==='failure');check(P::backupOutcome(['completed_at'=>1,'successful'=>true,'checksum'=>''])==='unknown');check(P::backupOutcome(['completed_at'=>1,'successful'=>true,'checksum'=>'sha1:'.str_repeat('a',40)])==='success');
check(P::backupOutcome(['completed_at'=>1,'successful'=>true,'checksum'=>'a'])==='unknown');check(P::backupOutcome(['completed_at'=>1,'successful'=>true,'checksum'=>'sha256:'.str_repeat('a',64)])==='success');
foreach([true,false] as $allowed){foreach([true,false] as $sent){check(P::authorizationOutcome($allowed,$sent)===($allowed?null:($sent?'unknown':'denied')));}}
$def=WorkflowDefinition::fromArray(['version'=>1,'nodes'=>[['id'=>'one','kind'=>'command','config'=>['server'=>$server,'command'=>'say test']]],'edges'=>[]]);P::assertSupported($def,$server,fn($p)=>true);check(true);reject(fn()=>P::assertSupported($def,$server,fn($p)=>false));reject(fn()=>P::assertSupported($def,'22222222-2222-2222-2222-222222222222',fn($p)=>true));
$http=WorkflowDefinition::fromArray(['version'=>1,'nodes'=>[['id'=>'one','kind'=>'http','config'=>['endpoint'=>'example','template'=>'example']]],'edges'=>[]]);reject(fn()=>P::assertSupported($http,$server,fn($p)=>true));
$sample=['version'=>1,'tables'=>[['name'=>'data','columns'=>['id','blob'],'schema'=>str_repeat('a',64),'rows'=>[[base64_encode('1'),base64_encode("\0\xff")],[base64_encode('2'),null]]]]];
check(S::decode(json_encode($sample))===$sample);check(S::identifier('valid_1')==='`valid_1`');
foreach(['','name`','a.b','a/b','a;DROP TABLE','a b',str_repeat('a',65)] as $id){reject(fn()=>S::identifier($id));}
foreach(['bad!',123,[],base64_encode('a').'=',null] as $i=>$v){if($i===4){continue;}$bad=$sample;$bad['tables'][0]['rows'][0][1]=$v;reject(fn()=>S::decode(json_encode($bad)));}
$bad=$sample;$bad['tables'][]=$bad['tables'][0];reject(fn()=>S::decode(json_encode($bad)));$bad=$sample;$bad['tables'][0]['schema']='sql';reject(fn()=>S::decode(json_encode($bad)));$bad=$sample;$bad['tables'][0]['columns']=['id','id'];reject(fn()=>S::decode(json_encode($bad)));$bad=$sample;$bad['tables'][0]['rows'][0]=['MQ=='];reject(fn()=>S::decode(json_encode($bad)));$bad=$sample;$bad['tables'][0]['rows']=array_fill(0,5001,['MQ==',null]);reject(fn()=>S::decode(json_encode($bad)));reject(fn()=>S::decode(str_repeat('x',S::MAX_BYTES+1)));echo "Stage 08 dispatch and snapshot: $count checks passed.\n";
