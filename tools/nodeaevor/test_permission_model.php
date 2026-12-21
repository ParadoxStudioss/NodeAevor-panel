<?php
// Framework-free Stage 04 candidate tests. These do not imply route enforcement.
require __DIR__ . '/../../app/Services/NodeAevor/Permissions/PermissionCatalog.php';
require __DIR__ . '/../../app/Services/NodeAevor/Permissions/ScopedPermissionEvaluator.php';
use Pterodactyl\Services\NodeAevor\Permissions\PermissionCatalog;
use Pterodactyl\Services\NodeAevor\Permissions\ScopedPermissionEvaluator;
$policy = new ScopedPermissionEvaluator();
$now = 1700000000;
$n = 0;
function check(bool $value, string $label): void { global $n; if (!$value) { throw new RuntimeException('FAIL: ' . $label); } $n++; }
function grant(string $action, array $scope, ?int $expires = null, bool $delegable = false): array { return ['action'=>$action,'scope'=>$scope,'expires_at'=>$expires,'delegable'=>$delegable]; }
function allowed(ScopedPermissionEvaluator $policy, bool $owner, array $grants, string $action, array $target = []): bool { global $now; return $policy->decide($owner,$grants,$action,$target,$now)['allowed']; }
$node = grant('servers.power', ['node_id'=>4,'customer_group_id'=>7], $now+60, true);
$server = ['server_id'=>9,'node_id'=>4,'location_id'=>3,'customer_group_id'=>7];
check(!allowed($policy,false,[],'servers.power',$server),'default deny');
check(allowed($policy,false,[$node],'servers.power',$server),'conjunctive scope matches');
check(!allowed($policy,false,[$node],'servers.power',array_replace($server,['node_id'=>5])),'cross-node denied');
check(!allowed($policy,false,[$node],'servers.power',array_replace($server,['customer_group_id'=>8])),'cross-customer denied');
check(!allowed($policy,false,[$node],'servers.power',['server_id'=>9,'node_id'=>4]),'missing customer scope denied');
check(!allowed($policy,false,[$node],'servers.power',['node_id'=>4,'customer_group_id'=>7]),'missing target identity denied');
check(!allowed($policy,false,[$node],'servers.power',array_replace($server,['node_id'=>'4'])),'string identity denied');
check(allowed($policy,false,[$node,grant('servers.power',['server_id'=>10])],'servers.power',['server_id'=>10]),'multiple grants OR');
check(!allowed($policy,false,[$node,grant('servers.power',['node_id'=>5,'customer_group_id'=>8])],'servers.power',array_replace($server,['node_id'=>5])),'no mixed scope smuggling');
check(!allowed($policy,false,[grant('servers.power',['global'=>true],$now)],'servers.power',$server),'expiry boundary');
check(!allowed($policy,false,[$node],'servers.files.read',$server+['path'=>'/config']),'staff role does not imply file access');
check(!allowed($policy,false,[$node,grant('servers.*',['global'=>true])],'servers.power',$server),'malformed grant invalidates set');
check(!allowed($policy,true,[],'unknown.action',[]),'owner unknown action denied');
check(allowed($policy,true,[],'ownership.transfer',[]),'owner reserved action');
check(!allowed($policy,true,[],'servers.power',[]),'owner missing target denied');
check(!allowed($policy,false,[grant('ownership.transfer',['global'=>true])],'ownership.transfer'),'owner cannot be assigned');
check(!$policy->validGrant(grant('nodes.read',[])),'empty scope not global');
check(!$policy->validGrant(grant('nodes.read',['global'=>true,'node_id'=>1])),'mixed global denied');
check(!$policy->validGrant(grant('nodes.read',['server_id'=>1])),'wrong scope dimension');
check(!$policy->validGrant(grant('nodes.read',['node_id'=>0])),'invalid id');
check(!$policy->validGrant(grant('nodes.read',['node_id'=>'1'])),'coerced id denied');
check(!$policy->validGrant(grant('nodes.read',['node_id'=>1],-1)),'invalid expiry');
check(!allowed($policy,false,[grant('nodes.read',['global'=>true])],'nodes.read',['node_id'=>1,'untrusted'=>true]),'unexpected target data denied');
$file = grant('servers.files.read',['server_id'=>9,'path_prefix'=>'/config'], $now+60, true);
check($policy->validGrant($file),'file scope valid');
foreach (['/config','/config/server.cfg','/config/dir/a'] as $path) { check(allowed($policy,false,[$file],'servers.files.read',['server_id'=>9,'path'=>$path]),'allowed path '.$path); }
foreach (['/configuration','/config2/a','/config/../secrets','/config//foo','/config/.','/config/%2e%2e/a','/config\\x','/config/','config/a',"/config/\0x"] as $path) { check(!allowed($policy,false,[$file],'servers.files.read',['server_id'=>9,'path'=>$path]),'denied path '.json_encode($path)); }
check(!allowed($policy,false,[$file],'servers.files.read',['server_id'=>8,'path'=>'/config/a']),'cross-server files denied');
check(!$policy->validGrant(grant('servers.files.read',['global'=>true])),'global file capability denied');
check(!$policy->validGrant(grant('servers.files.read',['server_id'=>9])),'path scope required');
check(!$policy->validGrant(grant('servers.files.read',['path_prefix'=>'/config'])),'server scope required');
$assign = grant('roles.assign',['global'=>true]);
check(!$policy->canDelegate(false,[$node],[$node],$now),'assign permission required');
check($policy->canDelegate(false,[$assign,$node],[grant('servers.power',['node_id'=>4,'customer_group_id'=>7,'server_id'=>9],$now+30)],$now),'narrow delegation');
check(!$policy->canDelegate(false,[$assign,$node],[grant('servers.power',['node_id'=>4],$now+30)],$now),'cannot remove customer constraint');
check(!$policy->canDelegate(false,[$assign,$node],[grant('servers.power',['global'=>true],$now+30)],$now),'cannot delegate globally');
check(!$policy->canDelegate(false,[$assign,$node],[grant('servers.power',['node_id'=>4,'customer_group_id'=>7],null)],$now),'cannot extend temporary authority indefinitely');
check(!$policy->canDelegate(false,[$assign,$node],[grant('servers.power',['node_id'=>4,'customer_group_id'=>7],$now+61)],$now),'cannot extend expiry');
check(!$policy->canDelegate(false,[$assign,$node],[grant('servers.delete',['node_id'=>4,'customer_group_id'=>7],$now+30)],$now),'cannot change action');
check(!$policy->canDelegate(false,[$assign,grant('servers.power',['node_id'=>4])],[grant('servers.power',['node_id'=>4])],$now),'nondelegable authority cannot assign');
check($policy->canDelegate(false,[$assign,$file],[grant('servers.files.read',['server_id'=>9,'path_prefix'=>'/config/game'],$now+10)],$now),'narrow file path delegation');
check(!$policy->canDelegate(false,[$assign,$file],[grant('servers.files.read',['server_id'=>9,'path_prefix'=>'/configuration'],$now+10)],$now),'path sibling delegation denied');
check(!$policy->canDelegate(true,[],[grant('ownership.transfer',['global'=>true])],$now),'owner cannot delegate reserved action');
check($policy->canDelegate(true,[],[grant('nodes.read',['global'=>true])],$now),'owner may delegate known action');
foreach (PermissionCatalog::templates() as $name=>$template) {
  foreach ($template['actions'] as $action) { check(isset(PermissionCatalog::actions()[$action]) && !PermissionCatalog::actions()[$action]['owner_only'],'known template action '.$name.' '.$action); }
}
check(!PermissionCatalog::templates()['owner']['assignable'],'owner template immutable');
check(PermissionCatalog::templates()['customer']['actions']===[],'customer access remains separate');
foreach (PermissionCatalog::actions() as $name=>$spec) {
  $target=[]; foreach ($spec['required'] as $key) { $target[$key]=$key==='path'?'/fixture':1; }
  check(!allowed($policy,false,[],$name,$target),'catalog default deny '.$name);
  check(allowed($policy,true,[],$name,$target),'owner known target '.$name);
}
echo "$n permission model checks passed; ".count(PermissionCatalog::actions())." named actions; ".count(PermissionCatalog::templates())." templates. No route cutover.\n";
