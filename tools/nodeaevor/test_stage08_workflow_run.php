<?php

declare(strict_types=1);
require __DIR__ . '/../../app/Services/NodeAevor/Stage08/WorkflowDefinition.php';
require __DIR__ . '/../../app/Services/NodeAevor/Stage08/WorkflowRun.php';
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowDefinition as Def;
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowRun as Run;
$count = 0;
function ok(bool $pass, string $msg): void { global $count; if (!$pass) throw new RuntimeException($msg); ++$count; }
function reject(callable $fn, string $msg): void { try { $fn(); } catch (LogicException|InvalidArgumentException $e) { ok(true, $msg); return; } ok(false, $msg); }
function n(string $id, string $kind, array $cfg, array $extra=[]): array { return ['id'=>$id,'kind'=>$kind,'config'=>$cfg]+$extra; }
function e(string $from,string $to,string $on='success'):array{return compact('from','to','on');}
function state(Run $run,string $node):string{return $run->status()['nodes'][$node]['state'];}
function restart(Run $run,Def $def):Run { $restored=Run::restore($def,json_decode(json_encode($run->journal(),JSON_THROW_ON_ERROR),true,512,JSON_THROW_ON_ERROR)); ok($restored->status()===$run->status(),'replay exact'); return $restored; }
function run(Def $d):Run{return Run::start($d,str_repeat('a',32),100);}
$s='0f926cb2-cf32-4e31-bb7a-501a9d172923';
$nodes=[n('warn','command',['server'=>$s,'command'=>'say private']),n('stop','power',['server'=>$s,'signal'=>'stop']),n('backup','backup',['server'=>$s],['max_attempts'=>2,'timeout_seconds'=>5]),n('start','power',['server'=>$s,'signal'=>'start']),n('notify','notification',['destination'=>'ops','template'=>'failed'])];
$d=Def::fromArray(['version'=>1,'nodes'=>$nodes,'edges'=>[e('warn','stop'),e('stop','backup'),e('backup','start'),e('backup','notify','failure')]]);
$r=run($d);ok(state($r,'warn')==='ready','entry');reject(fn()=>$r->claim('backup',100),'non-ready');$c=$r->claim('warn',100);ok(state($r,'warn')==='claimed','claimed');ok(!str_contains(json_encode($r->status()),'private'),'redacted');ok(!str_contains(json_encode($r->status()),$c['token']),'token redacted');$r=restart($r,$d);reject(fn()=>$r->claim('warn',101),'no replay dispatch');reject(fn()=>$r->finish('warn',str_repeat('f',32),'success',101),'stale token');$r->finish('warn',$c['token'],'success',101);$c=$r->claim('stop',101);$r->finish('stop',$c['token'],'success',102);$b=$r->claim('backup',102);$r->finish('backup',$b['token'],'no_effect',103);ok(state($r,'backup')==='ready','definitive retry');$r=restart($r,$d);$b2=$r->claim('backup',103);ok($b2['attempt']===2&&$b2['token']!==$b['token'],'fresh retry token');reject(fn()=>$r->finish('backup',$b['token'],'success',104),'stale retry');$r->finish('backup',$b2['token'],'no_effect',104);ok(state($r,'start')==='skipped'&&state($r,'notify')==='ready','failure branch');$c=$r->claim('notify',104);$r->finish('notify',$c['token'],'success',105);ok($r->status()['state']==='completed_with_failure','truthful completion');$r=restart($r,$d);reject(fn()=>$r->cancel(106),'completed cannot cancel');
$r=run($d);$c=$r->claim('warn',100);$r=restart($r,$d);$r->tick(160);ok($r->status()['state']==='unknown_reconcile','expired dispatch halts');reject(fn()=>$r->finish('warn',$c['token'],'success',161),'late response quarantined');$r=restart($r,$d);
$r=run($d);$c=$r->claim('warn',100);$r->finish('warn',$c['token'],'denied',101);ok($r->status()['state']==='authorization_denied','revocation halts');reject(fn()=>$r->claim('stop',101),'no more effects');
$r=run($d);$c=$r->claim('warn',100);$r->cancel(101);ok($r->status()['state']==='cancelled_reconcile','cancel during effect uncertain');$r=restart($r,$d);
$r=run($d);$r->cancel(100);ok($r->status()['state']==='cancelled','cancel before dispatch');
$r=run($d);$c=$r->claim('warn',100);$r->finish('warn',$c['token'],'success',160);ok($r->status()['state']==='unknown_reconcile','late completion is uncertain');
$d2=Def::fromArray(['version'=>1,'nodes'=>[n('condition','condition',['server'=>$s,'field'=>'server_state','operator'=>'eq','value'=>'running']),n('yes','delay',['seconds'=>10]),n('no','delay',['seconds'=>20]),n('join','backup',['server'=>$s],['join'=>'any'])],'edges'=>[e('condition','yes','true'),e('condition','no','false'),e('yes','join'),e('no','join')]]);
$r=run($d2);$c=$r->claim('condition',100);reject(fn()=>$r->finish('condition',$c['token'],'success',100),'condition requires boolean');$r->finish('condition',$c['token'],'true',101);ok(state($r,'yes')==='waiting'&&state($r,'no')==='skipped','condition branch');$r=restart($r,$d2);$r->tick(110);ok(state($r,'yes')==='waiting','delay not due');$r->tick(111);ok(state($r,'join')==='ready','any join');$c=$r->claim('join',111);$r->finish('join',$c['token'],'success',112);ok($r->status()['state']==='completed','success');$r=restart($r,$d2);
$j=$r->journal();reject(fn()=>Run::restore($d,$j),'different definition');$j['events'][0]['token']='bad';reject(fn()=>Run::restore($d2,$j),'invalid receipt');
$d3=Def::fromArray(['version'=>1,'nodes'=>[n('entry','delay',['seconds'=>1]),n('first','backup',['server'=>$s]),n('second','backup',['server'=>$s]),n('join','backup',['server'=>$s])],'edges'=>[e('entry','first'),e('entry','second'),e('first','join'),e('second','join')]]);
$r=run($d3);$r->tick(101);$a=$r->claim('first',101);$b=$r->claim('second',101);$r->finish('first',$a['token'],'success',102);ok(state($r,'join')==='pending','wait for both');$r->finish('second',$b['token'],'failure',103);ok(state($r,'join')==='skipped','all join rejects failed');ok($r->status()['state']==='completed_with_failure','parallel failure recorded');$r=restart($r,$d3);
$r=run($d3);$r->tick(101);$a=$r->claim('first',101);reject(fn()=>$r->claim('second',161),'expired claim blocks new dispatch');$r->tick(161);ok($r->status()['state']==='unknown_reconcile','tick expiration');
$r=run($d3);reject(fn()=>$r->tick(99),'clock regression');
echo "Stage 08 workflow run: $count checks passed.\n";
