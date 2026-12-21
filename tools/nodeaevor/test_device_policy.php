<?php
require __DIR__.'/../../app/Services/NodeAevor/TrustedDevices.php';
use Pterodactyl\Services\NodeAevor\TrustedDevices as D;
$row=(object)['user_id'=>4,'revoked_at'=>null,'created_at'=>90,'expires_at'=>120,'credential_stamp'=>str_repeat('a',64)];
$stamp=$row->credential_stamp;
$checks=[D::usable($row,4,$stamp,100),!D::usable($row,5,$stamp,100),!D::usable($row,4,str_repeat('b',64),100),!D::usable($row,4,$stamp,120),!D::usable($row,4,$stamp,89),!D::usable((object)array_replace((array)$row,['revoked_at'=>99]),4,$stamp,100),D::LIFETIME===2592000];
foreach($checks as $i=>$ok) { if (!$ok) throw new RuntimeException('Device policy check '.($i+1).' failed'); }
echo count($checks)." device policy checks passed\n";
