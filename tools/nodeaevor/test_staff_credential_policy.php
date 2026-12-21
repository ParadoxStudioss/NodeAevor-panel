<?php
require __DIR__.'/../../app/Services/NodeAevor/Permissions/StaffCredentialPolicy.php';
use Pterodactyl\Services\NodeAevor\Permissions\StaffCredentialPolicy as P;
$n=0; function check(bool $value): void { global $n; ++$n; if (!$value) throw new RuntimeException("check $n failed"); }
check(P::validToken('na_staff_'.str_repeat('a',64))); foreach ([null,'legacy',str_repeat('a',64),'na_staff_'.str_repeat('A',64),'na_staff_'.str_repeat('a',63)] as $token) check(!P::validToken($token));
check(P::normalizeIp('2001:0db8:0:0:0:0:0:1')==='2001:db8::1'); check(P::normalizeIp(null)===null);
foreach (['127.0.0.0/8','bad','127.0.0.1,127.0.0.2'] as $ip) { try { P::normalizeIp($ip); check(false); } catch (InvalidArgumentException $e) { check(true); } }
$now=1234; $base=['server_id'=>4,'revoked_at'=>null,'created_at'=>1200,'expires_at'=>1300,'credential_stamp'=>'stamp','role_head'=>'head','allowed_ip'=>'127.0.0.1'];
check(P::usable((object)$base,4,$now,'stamp','head','127.0.0.1'));
foreach (['server_id'=>5,'revoked_at'=>1234,'created_at'=>1235,'expires_at'=>1234,'credential_stamp'=>'changed','role_head'=>'changed','allowed_ip'=>'127.0.0.2'] as $key=>$value) check(!P::usable((object)array_replace($base,[$key=>$value]),4,$now,'stamp','head','127.0.0.1'));
check(!P::usable((object)$base,4,$now,'stamp','head',null));
echo "$n scoped credential checks passed\n";
