<?php
require __DIR__.'/../../app/Services/NodeAevor/Stage17/PlayerStatus.php';
use Pterodactyl\Services\NodeAevor\Stage17\PlayerStatus as S;
$n=0;$check=function($ok)use(&$n){if(!$ok)throw new RuntimeException('check failed');$n++;};
$raw=['capability'=>'nodeaevor.minecraft.status.v1','state'=>'observed','counts'=>['online'=>2,'max'=>20,'protocol'=>767,'sample'=>['private']],'observed_at'=>1000];
$check(S::project($raw,1000)===['state'=>'observed','counts'=>['online'=>2,'max'=>20,'protocol'=>767],'observed_at'=>1000]);
foreach([null,[],array_replace($raw,['observed_at'=>969]),array_replace($raw,['observed_at'=>1006]),array_replace($raw,['capability'=>'stock']),array_replace($raw,['state'=>'unknown']),array_replace($raw,['counts'=>['online'=>21,'max'=>20,'protocol'=>767]]),array_replace($raw,['counts'=>['online'=>true,'max'=>20,'protocol'=>767]]),array_replace($raw,['counts'=>['online'=>2,'max'=>100001,'protocol'=>767]])] as $input)$check(S::project($input,1000)['state']==='unknown');
echo "$n Minecraft player status checks passed\n";
