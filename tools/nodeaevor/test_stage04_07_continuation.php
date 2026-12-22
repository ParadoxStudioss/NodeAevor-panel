<?php
require __DIR__.'/../../app/Services/NodeAevor/Stage07/FileRevision.php';
require __DIR__.'/../../app/Services/NodeAevor/Permissions/StaffCredentialPolicy.php';
use Pterodactyl\Services\NodeAevor\Stage07\FileRevision as F;
use Pterodactyl\Services\NodeAevor\Permissions\StaffCredentialPolicy as P;
$n=0;function check($ok){global $n;++$n;if(!$ok)throw new RuntimeException("check $n failed");}
check(F::findLine("first\nError hello\nerror",'ERROR')===2);check(F::findLine('foo','bar')===null);check(F::findLine("a\0b",'a')===null);check(F::findLine(str_repeat('a',65537),'a')===null);check(F::findLine('a',' ')===null);check(F::findLine('hello',' hello ')===1);check(F::findLine("\xff",'x')===null);check(F::findLine('x',str_repeat('x',481))===null);
foreach(['start','stop','restart'] as $x)check(P::powerAction($x));foreach(['kill','START','console','',null,[],1] as $x)check(!P::powerAction($x));echo "$n continuation policy assertions passed\n";
