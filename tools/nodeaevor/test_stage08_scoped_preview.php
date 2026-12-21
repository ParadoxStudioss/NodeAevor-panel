<?php

declare(strict_types=1);
require __DIR__.'/../../app/Services/NodeAevor/Stage08/WorkflowDefinition.php';
require __DIR__.'/../../app/Services/NodeAevor/Stage08/ScopedWorkflowPreview.php';
require __DIR__.'/../../app/Services/NodeAevor/Stage08/RestoreAttempt.php';
use Pterodactyl\Services\NodeAevor\Stage08\ScopedWorkflowPreview;
use Pterodactyl\Services\NodeAevor\Stage08\RestoreAttempt;
$n=0;
function test(bool $condition, string $label): void { global $n; if (!$condition) throw new RuntimeException($label); ++$n; }
$id='0f926cb2-cf32-4e31-bb7a-501a9d172923';
$graph=['version'=>1,'nodes'=>[['id'=>'warn','kind'=>'command','config'=>['server'=>$id,'command'=>'say private-test']],['id'=>'stop','kind'=>'power','config'=>['server'=>$id,'signal'=>'stop']],['id'=>'delay','kind'=>'delay','config'=>['seconds'=>15]]],'edges'=>[['from'=>'warn','to'=>'stop','on'=>'success'],['from'=>'stop','to'=>'delay','on'=>'success']]];
$json=json_encode($graph,JSON_THROW_ON_ERROR);
$p=ScopedWorkflowPreview::compile($json,$id,fn($permission)=>$permission==='control.console');
$steps=array_column($p['steps'],null,'id');
test($steps['warn']['permission_preview']==='allowed','allowed');
test($steps['stop']['permission_preview']==='denied','denied');
test($steps['delay']['permission_preview']==='not_required','delay');
test($p['execution_authorized']===false&&$p['effects_performed']===0,'no effects');
test(!str_contains(json_encode($p),'private-test')&&!str_contains(json_encode($p),$id),'redaction');
try { ScopedWorkflowPreview::compile($json,'0f926cb2-cf32-4e31-bb7a-501a9d172924',fn()=>true); throw new RuntimeException('cross server accepted'); } catch (InvalidArgumentException $e) { test(true,'cross server rejected'); }
$a=(object)['state'=>'pending','backup_id'=>2,'attempt'=>$id];
test(RestoreAttempt::matches($a,2,$id),'matching');
test(!RestoreAttempt::matches($a,3,$id),'wrong backup');
test(!RestoreAttempt::matches($a,2,null),'missing token');
test(!RestoreAttempt::matches($a,2,'0f926cb2-cf32-4e31-bb7a-501a9d172924'),'stale token');
$a->state='uncertain';test(RestoreAttempt::matches($a,2,$id),'uncertain');
$a->state='succeeded';test(!RestoreAttempt::matches($a,2,$id),'terminal');
echo "$n scoped workflow and restore identity checks passed\n";
