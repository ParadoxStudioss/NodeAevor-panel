<?php
require __DIR__.'/../../app/Services/NodeAevor/Stage08/WorkflowTriggerPolicy.php';
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowTriggerPolicy as P;
$secret=str_repeat('a',64);$ts='1797350000';$body='{"event_id":"fixture-123","event":"maintenance.requested"}';$sig=hash_hmac('sha256',$ts.'.'.$body,$secret);$checks=0;
if(P::signedEvent($secret,$body,$ts,$sig,(int)$ts)!==['event_id'=>'fixture-123','event'=>'maintenance.requested']){throw new RuntimeException('valid event rejected');}$checks++;
foreach([[$secret,$body,$ts,$sig,(int)$ts+301],[$secret,$body.' ',$ts,$sig,(int)$ts],['wrong',$body,$ts,$sig,(int)$ts],[$secret,$body,'invalid',$sig,(int)$ts],[$secret,$body,$ts,'invalid',(int)$ts],[$secret,str_repeat('x',4097),$ts,$sig,(int)$ts]] as $args){try{P::signedEvent(...$args);throw new LogicException('invalid event accepted');}catch(InvalidArgumentException){$checks++;}}
foreach(['{"event_id":"../bad","event":"maintenance.requested"}','{"event_id":"ok","event":"https://bad"}','{"event_id":"ok","event":"good","payload":"secret"}'] as $bad){try{P::signedEvent($secret,$bad,$ts,hash_hmac('sha256',$ts.'.'.$bad,$secret),(int)$ts);throw new LogicException('invalid event accepted');}catch(InvalidArgumentException){$checks++;}}
echo "Stage 08 trigger signature policy: $checks checks passed. Cron/DST integration requires locked CronExpression dependency.\n";
