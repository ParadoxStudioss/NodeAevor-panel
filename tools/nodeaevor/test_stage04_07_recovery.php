<?php
foreach (['Permissions/PermissionCatalog','Permissions/ScopedPermissionEvaluator','Permissions/RoleDefinition','Stage05/WorkspaceFilter','Stage07/FileRevision','Stage09/StaffInventory'] as $name) require __DIR__.'/../../app/Services/NodeAevor/'.$name.'.php';
use Pterodactyl\Services\NodeAevor\Permissions\{RoleDefinition,ScopedPermissionEvaluator};
use Pterodactyl\Services\NodeAevor\Stage05\WorkspaceFilter as W;
use Pterodactyl\Services\NodeAevor\Stage07\FileRevision as F;
use Pterodactyl\Services\NodeAevor\Stage09\StaffInventory;
$n=0;
function check(bool $ok):void {global $n; ++$n; if (!$ok) throw new RuntimeException("check $n failed");}
function reject(callable $fn):void {try {$fn();} catch (InvalidArgumentException $e) {check(true);return;} check(false);}
foreach (['/a.txt','/folder name/config.yml','/世界.txt'] as $p) check(F::path($p));
foreach (['','/','foo','//a','/a/','/a/../b','/./a','/a\\b','/a%2fb',"/a\0b","/a\nb",str_repeat('a',4097)] as $p) check(!F::path($p));
check(F::text('')); check(F::text('こんにちは')); check(!F::text("a\0b")); check(!F::text("\xff")); check(F::text(str_repeat('a',32),32)); check(!F::text(str_repeat('a',33),32));
check(F::matches(F::digest('a'),'a')); check(!F::matches(F::digest('a'),'b')); check(!F::matches('fake','a'));
$id='11111111-2222-3333-4444-555555555555'; $id2='aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
check(W::ids(null)===null); check(W::ids('none')===[]); check(W::ids("$id,$id2,$id")===[$id,$id2]);
foreach (['',[], 'other', "$id,",str_repeat("$id,",101)] as $v) reject(fn()=>W::ids($v));
$grant=['action'=>'servers.read','scope'=>['customer_group_id'=>2,'node_id'=>3],'expires_at'=>null,'delegable'=>false];
reject(fn()=>RoleDefinition::normalize('Support','','#123456',[$grant]));
$role=RoleDefinition::normalize('Support','','#123456',[$grant],true); check($role['grants'][0]['scope']['customer_group_id']===2);
$e=new ScopedPermissionEvaluator(); $target=['server_id'=>4,'node_id'=>3,'location_id'=>1,'customer_group_id'=>2];
check($e->decide(false,[$grant],'servers.read',$target,100)['allowed']);
check(!$e->decide(false,[$grant],'servers.read',array_replace($target,['customer_group_id'=>5]),100)['allowed']);
check(!$e->decide(false,[$grant],'servers.read',array_replace($target,['node_id'=>5]),100)['allowed']);
unset($target['customer_group_id']); check(!$e->decide(false,[$grant],'servers.read',$target,100)['allowed']);
check(StaffInventory::clauses([$grant],100)===[]); check(StaffInventory::clauses([$grant],100,true)===[$grant['scope']]);
echo "$n recovery policy checks passed\n";
