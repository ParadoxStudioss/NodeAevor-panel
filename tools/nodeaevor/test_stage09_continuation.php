<?php
foreach(['ProvisioningPolicy','TemplateManifest','QuotaPolicy','LifecyclePolicy','ModuleRegistry','SignedModuleCatalog','SelfServicePolicy'] as $name) require __DIR__.'/../../app/Services/NodeAevor/Stage09/'.$name.'.php';
use Pterodactyl\Services\NodeAevor\Stage09\{LifecyclePolicy as L,ModuleRegistry as M,SignedModuleCatalog as C,SelfServicePolicy as S,TemplateManifest as T};
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
function reject(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException|JsonException){check(true,$label);return;}check(false,$label);}
foreach(['suspended','restoring_backup'] as $status)foreach([true,false] as $success)foreach([true,false] as $reinstall)check(L::callbackStatus($status,$success,$reinstall)===$status,'protected state '.$status);
check(L::callbackStatus('installing',true,false)===null,'successful callback clears install state');
check(L::callbackStatus('installing',false,false)==='install_failed','initial install failed');
check(L::callbackStatus('installing',false,true)==='reinstall_failed','reinstall failed');
check(L::entry('dispatch_acknowledged','installing','installing')===['event'=>'dispatch_acknowledged','before_status'=>'installing','after_status'=>'installing'],'fixed non-secret event projection');
reject(fn()=>L::entry('echo secret','installing',null),'reject unrecognized event');reject(fn()=>L::entry('manual_status','arbitrary',null),'reject unrecognized status');
$template=['version'=>1,'name'=>'Approved game','egg_id'=>2,'egg_digest'=>str_repeat('a',64),'image'=>'java:21','memory'=>1024,'disk'=>4096,'cpu'=>100,'swap'=>0,'io'=>500,'database_limit'=>0,'allocation_limit'=>1,'backup_limit'=>1];
$id=str_repeat('b',32);$templates=[$id=>$template];$quota=['servers'=>2,'memory'=>4096,'disk'=>8192,'cpu'=>200];
$offer=['template_id'=>$id,'template_digest'=>T::digest(T::normalize($template)),'node_id'=>4,'allocation_ids'=>[5,3],'allowed_users'=>[7,9]];
check(S::offer($offer,7,$templates,$quota)['allocation_ids']===[3,5],'pinned eligible offer and sorted pool');
reject(fn()=>S::offer($offer,8,$templates,$quota),'deny unlisted account');
reject(fn()=>S::offer($offer,7,$templates,[]),'deny unlimited account');
foreach(array_keys($quota) as $key){$bad=$quota;unset($bad[$key]);reject(fn()=>S::offer($offer,7,$templates,$bad),'missing finite quota '.$key);}
foreach(['owner_id','startup','environment','image'] as $key)reject(fn()=>S::offer($offer+[$key=>'injected'],7,$templates,$quota),'deny offer override '.$key);
foreach([[],[0],[3,3],['3'],[3.5],range(1,1001)] as $ports){$bad=$offer;$bad['allocation_ids']=$ports;reject(fn()=>S::offer($bad,7,$templates,$quota),'deny malformed pool');}
$changed=$templates;$changed[$id]['allocation_limit']=2;$changedOffer=$offer;$changedOffer['template_digest']=T::digest(T::normalize($changed[$id]));reject(fn()=>S::offer($changedOffer,7,$changed,$quota),'reject additional allocation permission');
$changed=$templates;$changed[$id]['memory']=2048;reject(fn()=>S::offer($offer,7,$changed,$quota),'changed reviewed template');
$bad=$quota;$bad['memory']=512;reject(fn()=>S::offer($offer,7,$templates,$bad),'offer exceeds account quota');
if(function_exists('sodium_crypto_sign_keypair')){
    $keys=sodium_crypto_sign_keypair();$pub=base64_encode(sodium_crypto_sign_publickey($keys));$secret=sodium_crypto_sign_secretkey($keys);
    $module=['id'=>'nodeaevor.admin-inventory','version'=>'1.0.0','description'=>'Inventory','requires'=>[],'capabilities'=>['admin.inventory.widget.v1']];
    $doc=['version'=>1,'runtime'=>'nodeaevor-module-v1','modules'=>[$module]];
    $signed=fn($d)=>json_encode($d,JSON_THROW_ON_ERROR);
    $inspect=function($d)use($pub,$secret,$signed){$bytes=$signed($d);return C::inspect($bytes,base64_encode(sodium_crypto_sign_detached($bytes,$secret)),$pub);};
    check($inspect($doc)['modules'][$module['id']]['matches_bundled'],'verified exact bundled metadata');
    $bad=$doc;$bad['modules'][0]['version']='2.0.0';check(!$inspect($bad)['modules'][$module['id']]['matches_bundled'],'version mismatch is not compatible');
    $bad=$doc;$bad['modules'][0]['capabilities']=['admin.root'];check(!$inspect($bad)['modules'][$module['id']]['matches_bundled'],'signed metadata cannot expand capabilities');
    $bad=$doc;$bad['runtime']='future';reject(fn()=>$inspect($bad),'reject unsupported runtime');
    $bad=$doc;$bad['modules'][]=$module;reject(fn()=>$inspect($bad),'reject duplicate module');
    $bad=$doc;$bad['modules'][0]['url']='https://example.test/a.php';reject(fn()=>$inspect($bad),'reject executable URL field');
    $bad=$doc;$bad['modules'][0]['description']='<script>';reject(fn()=>$inspect($bad),'reject markup');
    $bad=$doc;$bad['modules'][0]['requires']=['x','x'];reject(fn()=>$inspect($bad),'reject invalid duplicate list');
    $bytes=$signed($doc);$sig=base64_encode(sodium_crypto_sign_detached($bytes,$secret));reject(fn()=>C::inspect($bytes.' ',$sig,$pub),'tampered bytes');reject(fn()=>C::inspect($bytes,$sig,base64_encode(random_bytes(32))),'untrusted key');reject(fn()=>C::inspect($bytes,'bad',$pub),'bad signature');
}else{throw new RuntimeException('Sodium missing; cannot qualify catalog signature tests.');}
$receipt = (object) ['id' => 'request-1', 'user_id' => 8, 'server_id' => 14, 'state' => 'acknowledged'];
$server = (object) ['id' => 14, 'owner_id' => 8, 'external_id' => 'na-provision-request-1', 'status' => 'install_failed'];
check(S::panelState($receipt, $server) === 'install_failed', 'acknowledgement is independent of installer failure');
check(S::panelState($receipt, null) === 'unknown', 'missing server has no current state');
foreach (['owner_id' => 9, 'id' => 3, 'external_id' => null, 'status' => 'unrecognized'] as $key => $value) {
    $different = clone $server;
    $different->$key = $value;
    check(S::panelState($receipt, $different) === 'unknown', 'no projected status for mismatched '.$key);
}
$server->status = null;
check(S::panelState($receipt, $server) === 'installed', 'installed record without power inference');
$receipt->state = 'uncertain';
check(S::panelState($receipt, $server) === 'unknown', 'unresolved request does not project a server');
echo "Stage 09 continuation: $n checks passed.\n";
