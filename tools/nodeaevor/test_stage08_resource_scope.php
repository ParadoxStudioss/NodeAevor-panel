<?php
require __DIR__.'/../../app/Services/NodeAevor/Stage08/ResourceScope.php';
use Pterodactyl\Services\NodeAevor\Stage08\ResourceScope as S;
$n=0;function ck($x){global $n;if(!$x)throw new RuntimeException('check '.($n+1));$n++;}
$s=S::normalize(['database'=>[2,1,1],'backup'=>[]]);ck($s===['backup'=>[],'database'=>[1,2]]);ck(S::allows($s,'database',1));ck(!S::allows($s,'database',3));ck(!S::allows($s,'backup',1));ck(S::allows($s,'allocation',1));ck(!S::permitsAbility($s,'database.create'));ck(S::permitsAbility($s,'allocation.create'));ck(!S::permitsAbility($s,'user.create'));ck(!S::permitsAbility($s,'user.delete'));ck(!S::permitsAbility($s,'schedule.update'));ck(S::permitsAbility($s,'database.read'));ck(S::permitsAbility([],'schedule.update'));
foreach([['database'=>['1']],['database'=>[0]],['database'=>[-1]],['bad'=>[]],['database'=>[1=>1]],['database'=>range(1,201)],['database'=>null],['database'=>[4294967296]]] as $invalid){try{S::normalize($invalid);ck(false);}catch(InvalidArgumentException){ck(true);}}
echo "Resource scope: $n checks passed.\n";
