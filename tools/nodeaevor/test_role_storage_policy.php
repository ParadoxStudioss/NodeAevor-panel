<?php
foreach (['PermissionCatalog','ScopedPermissionEvaluator','RoleDefinition','RoleAudit'] as $name) require __DIR__.'/../../app/Services/NodeAevor/Permissions/'.$name.'.php';
use Pterodactyl\Services\NodeAevor\Permissions\RoleDefinition;
use Pterodactyl\Services\NodeAevor\Permissions\RoleAudit;
$n=0;
function check(bool $value): void { global $n; ++$n; if (!$value) throw new RuntimeException("check $n failed"); }
function reject(callable $fn): void { try { $fn(); } catch (InvalidArgumentException $e) { check(true); return; } check(false); }
$grant=['action'=>'servers.read','scope'=>['node_id'=>4,'location_id'=>3],'expires_at'=>null,'delegable'=>false];
$role=RoleDefinition::normalize('Support 1','Scoped read','#5484ea',[$grant]);
check($role['color']==='#5484EA'); check(array_keys($role['grants'][0]['scope'])===['location_id','node_id']);
check(RoleDefinition::normalize('Empty','','#ffffff',[])['grants']===[]);
foreach (['Owner','owner','  OWNER ','<script>','x/y','',str_repeat('a',81)] as $name) reject(fn()=>RoleDefinition::normalize($name,'','#5484ea',[]));
reject(fn()=>RoleDefinition::normalize('X',"a\n",'#badbad',[]));
reject(fn()=>RoleDefinition::normalize('X','','red',[]));
reject(fn()=>RoleDefinition::normalize('X','','#abcdef',[$grant,$grant]));
reject(fn()=>RoleDefinition::normalize('X','','#abcdef',[array_replace($grant,['scope'=>['customer_group_id'=>1]])]));
reject(fn()=>RoleDefinition::normalize('X','','#abcdef',[array_replace($grant,['action'=>'roles.cutover','scope'=>['global'=>true]])]));
reject(fn()=>RoleDefinition::normalize('X','','#abcdef',[array_replace($grant,['scope'=>['node_id'=>'4']])]));
reject(fn()=>RoleDefinition::normalize('X','','#abcdef',[array_replace($grant,['expires_at'=>'123'])]));
$r=['actor_id'=>4,'role_id'=>5,'action'=>'create','occurred_at'=>1234,'correlation_id'=>'abc','payload'=>'{}','previous_digest'=>str_repeat('0',64)];
$d=RoleAudit::digest($r,'test-key'); check(strlen($d)===64); check(hash_equals($d,RoleAudit::digest($r,'test-key')));
foreach ($r as $k=>$v) { $new=$r; $new[$k]=is_int($v)?$v+1:$v.'x'; check(!hash_equals($d,RoleAudit::digest($new,'test-key'))); }
check(!hash_equals($d,RoleAudit::digest($r,'different-key')));
echo "$n role normalization and audit policy checks passed\n";
