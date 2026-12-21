<?php
foreach(['AllocationPolicy','TransferPolicy','FleetPlan'] as $name) require __DIR__.'/../../app/Services/NodeAevor/Stage10/'.$name.'.php';
use Pterodactyl\Services\NodeAevor\Stage10\AllocationPolicy as A;
use Pterodactyl\Services\NodeAevor\Stage10\TransferPolicy as T;
use Pterodactyl\Services\NodeAevor\Stage10\FleetPlan as F;
$n=0;function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException($label);$n++;echo "PASS $label\n";}
function reject(callable $fn):bool{try{$fn();return false;}catch(InvalidArgumentException){return true;}}
check(A::ports([25565,'25565-25567',65535])===[25565,25566,25567,65535],'sorted, deduplicated ports');
check(A::ports(['1025-2024'])===range(1025,2024),'exact maximum range');
foreach([[1024],[65536],['25567-25565'],['1025-2025'],['65535-65536'],['1e4'],['2.5e4'],[[25565]],[],[true],[' 25565'],['25565-'],[null]] as $i=>$bad)check(reject(fn()=>A::ports($bad)),'reject malformed or out-of-bound ports '.$i);
check(reject(fn()=>A::ports(['1025-2024'],128)),'reject cartesian expansion before DB');
check(reject(fn()=>A::ports([25565],129)),'reject oversized address block');
$attempt=str_repeat('a',32);$t=(object)['old_node'=>1,'new_node'=>2,'nodeaevor_attempt'=>$attempt,'successful'=>null];
check(T::attempt(null,null),'stock callback contract');check(!T::attempt($attempt,null),'stock callback refused on paired attempt');check(!T::attempt($attempt,str_repeat('b',32)),'old attempt refused');check(!T::attempt($attempt,[$attempt]),'array attempt refused');check(T::attempt($attempt,$attempt),'exact attempt accepted');
check(T::callback($t,2,$attempt,true,1)==='commit','target may commit exact attempt');
check(T::callback($t,1,$attempt,true,1)==='reject','source may not commit');
check(T::callback($t,3,$attempt,false,1)==='reject','unrelated node refused');
check(T::callback($t,1,$attempt,false,1)==='uncertain','source transport failure retains reservation');
check(T::callback($t,2,$attempt,false,1)==='fail','target confirms failed receive');
check(T::callback($t,2,str_repeat('b',32),true,1)==='reject','stale success refused');
check(T::callback($t,2,$attempt,true,2)==='reject','changed binding refused');
$t->successful=true;check(T::callback($t,2,$attempt,true,2)==='duplicate','acknowledged target replay idempotent');check(T::callback($t,2,$attempt,false,2)==='reject','late failure cannot undo commit');check(T::callback($t,2,$attempt,true,3)==='reject','ack replay cannot authorize obsolete binding');
$t->successful=false;check(T::callback($t,2,$attempt,false,1)==='duplicate','duplicate target failure idempotent');check(T::callback($t,2,$attempt,true,1)==='reject','late success cannot undo failure');
$t->successful=null;$t->nodeaevor_attempt=null;check(T::callback($t,1,null,false,1)==='fail','stock source failure retained');
$r=[(object)['id'=>10,'node_id'=>2,'server_id'=>4],(object)['id'=>11,'node_id'=>2,'server_id'=>4]];check(T::owned([10,11],$r,2,4),'all reservations match');check(!T::owned([10,12],$r,2,4),'missing reservation rejected');check(!T::owned([10,11],$r,2,3),'different owner rejected');check(!T::owned([10,11],$r,1,4),'different node rejected');check(!T::owned([10,11],[$r[0],$r[0]],2,4),'duplicate allocation rejected');
check(T::capacity(1000,0,500,500),'exact capacity admitted');check(!T::capacity(1000,0,500,501),'over capacity rejected');check(T::capacity(1000,50,1000,500),'configured overcommit respected');check(T::capacity(1000,-1,1000,500),'explicit unlimited overcommit');check(!T::capacity(1000,0,0,0),'unbounded server refused');check(!T::capacity(1000,-2,0,1),'invalid overcommit refused');
$s=function($id,$mem,$ports,$pending=false,$status=null){return (object)['id'=>$id,'node_id'=>1,'memory'=>$mem,'disk'=>100,'ports'=>$ports,'pending'=>$pending,'status'=>$status];};
$a=function($id,$node=2,$owner=null){return (object)['id'=>$id,'node_id'=>$node,'server_id'=>$owner];};
$b=['memory'=>1000,'disk'=>1000,'memory_overallocate'=>0,'disk_overallocate'=>0,'memory_used'=>100,'disk_used'=>100,'maintenance'=>false,'unbounded'=>false];
$servers=[$s(1,400,2),$s(2,600,1),$s(3,400,1),$s(4,1,1,true),$s(5,1,1)];$ports=[$a(4),$a(2),$a(3)];$plan=F::evacuation(1,2,$servers,$ports,$b);
check($plan['entries'][0]['allocation_ids']===[2,3],'deterministic port selection');check($plan['entries'][1]['state']==='insufficient_capacity','insufficient capacity does not consume ports');check($plan['entries'][2]['allocation_ids']===[4],'different server gets disjoint ports');check($plan['entries'][3]['state']==='server_unavailable','pending transfer excluded');check($plan['entries'][4]['state']==='insufficient_ports','exhausted destination pool blocked');check($plan['projected_memory']===900&&$plan['projected_disk']===300,'projected aggregate capacity');check($plan===F::evacuation(1,2,$servers,array_reverse($ports),$b),'stable digest independent of port order');
check(F::evacuation(1,2,$servers,$ports,array_replace($b,['maintenance'=>true]))['entries'][0]['state']==='target_unavailable','maintenance target blocked');check(F::evacuation(1,2,$servers,$ports,array_replace($b,['unbounded'=>true]))['entries'][0]['state']==='target_unavailable','unknown target capacity blocked');check(reject(fn()=>F::evacuation(1,1,$servers,$ports,$b)),'same node refused');check(reject(fn()=>F::evacuation(1,2,$servers,[$a(4,3)],$b)),'cross-node free port refused');check(reject(fn()=>F::evacuation(1,2,$servers,[$a(4,2,5)],$b)),'assigned port refused');check(reject(fn()=>F::evacuation(1,2,$servers,[$a(4),$a(4)],$b)),'duplicate port refused');
echo "Stage 10 policy: $n checks passed.\n";
