<?php

declare(strict_types=1);
foreach (['WorkflowDefinition','WorkflowRun','LocalWorkflowJournal'] as $class) require __DIR__ . '/../../app/Services/NodeAevor/Stage08/' . $class . '.php';
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowDefinition as Def;
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowRun as Run;
use Pterodactyl\Services\NodeAevor\Stage08\LocalWorkflowJournal as Store;
$count=0;
function ok(bool $pass,string $msg):void{global $count;if(!$pass)throw new RuntimeException($msg);++$count;}
function reject(callable $fn,string $msg):void{try{$fn();}catch(RuntimeException|InvalidArgumentException $e){ok(true,$msg);return;}ok(false,$msg);}
$root=sys_get_temp_dir().'/na-journal-'.bin2hex(random_bytes(12));mkdir($root,0700);$id=str_repeat('a',32);
try {
 $def=Def::fromArray(['version'=>1,'nodes'=>[['id'=>'backup','kind'=>'backup','config'=>['server'=>'0f926cb2-cf32-4e31-bb7a-501a9d172923']]],'edges'=>[]]);
 $r=Run::start($def,$id,100);$s=new Store($root);$s->create($r);reject(fn()=>$s->create($r),'duplicate run');
 $other=$s->load($id,$def);$claim=$r->claim('backup',101);$s->append($r,0);$other->claim('backup',101);reject(fn()=>$s->append($other,0),'stale concurrent writer');
 $fresh=(new Store($root))->load($id,$def);ok($fresh->status()===$r->status(),'durable exact replay');ok($fresh->status()['nodes']['backup']['state']==='claimed','no redispatch on restart');
 $fresh->finish('backup',$claim['token'],'success',102);$s->append($fresh,1);ok((new Store($root))->load($id,$def)->status()['state']==='completed','durable completion');reject(fn()=>$s->append($fresh,1),'duplicate append');
 ok((fileperms($root.'/'.$id.'.json')&0777)===0600,'private journal');ok((fileperms($root.'/'.$id.'.lock')&0777)===0600,'private lock');ok(count(glob($root.'/.pending-*'))===0,'no orphan');
 reject(fn()=>$s->load('../escape',$def),'traversal');reject(fn()=>new Store(sys_get_temp_dir()),'unsafe root');
 $bad=str_repeat('b',32);symlink($root.'/'.$id.'.json',$root.'/'.$bad.'.json');reject(fn()=>$s->load($bad,$def),'symlink refusal');
} finally {foreach(glob($root.'/*') as $f)unlink($f);foreach(glob($root.'/.pending-*') as $f)unlink($f);rmdir($root);}
echo "Stage 08 local journal: $count checks passed.\n";
