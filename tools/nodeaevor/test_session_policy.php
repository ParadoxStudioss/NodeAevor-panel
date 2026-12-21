<?php
require __DIR__ . '/../../app/Services/NodeAevor/SessionPolicy.php';
use Pterodactyl\Services\NodeAevor\SessionPolicy as P;
$now = 2000000; $stamp = str_repeat('a',64);
$base = ['user_id'=>4,'revoked_at'=>null,'authenticated_at'=>$now-100,'last_seen_at'=>$now-20,'expires_at'=>$now+3600,'credential_stamp'=>$stamp];
$n=0;
function check(bool $value): void { global $n; ++$n; if (!$value) throw new RuntimeException("check $n failed"); }
check(P::active((object)$base,4,$stamp,$now,60));
foreach (['user_id'=>5,'revoked_at'=>$now,'authenticated_at'=>$now+1,'last_seen_at'=>$now+1,'expires_at'=>$now,'credential_stamp'=>str_repeat('b',64)] as $key=>$value) {
    check(!P::active((object)array_replace($base,[$key=>$value]),4,$stamp,$now,60));
}
check(!P::active((object)array_replace($base,['last_seen_at'=>$now-60]),4,$stamp,$now,60));
check(!P::active((object)array_replace($base,['last_seen_at'=>$now-101]),4,$stamp,$now,1000));
check(P::recent((object)$base,$now));
check(!P::recent((object)array_replace($base,['authenticated_at'=>$now-600]),$now));
check(!P::recent((object)array_replace($base,['authenticated_at'=>$now+1]),$now));
echo "$n session policy checks passed\n";
