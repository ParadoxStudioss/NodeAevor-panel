<?php
require __DIR__.'/../../app/Services/NodeAevor/Stage07/FileRevision.php';
require __DIR__.'/../../app/Services/NodeAevor/Stage18/GameProfile.php';
use Pterodactyl\Services\NodeAevor\Stage18\GameProfile as P;
$d=str_repeat('a',64);
$row=['game'=>'fivem','egg_digest'=>$d,'config_files'=>['/server.cfg'],'resource_root'=>'/resources'];
$checks=[
 P::normalize($row,$d)['label']==='FiveM',
 P::normalize($row,str_repeat('b',64))===null,
 P::normalize(array_replace($row,['config_files'=>['/../secret']]),$d)===null,
 P::normalize(array_replace($row,['game'=>'rust']),$d)===null,
 P::normalize(array_replace($row,['game'=>'rust','resource_root'=>null]),$d)['label']==='Rust',
 P::resourceDirectory('/resources','[local]')==='/resources/[local]',
 P::resourceDirectory('/resources','../other')===null,
 P::resourceDirectory('/resources','[../x]')===null,
 P::directories([['name'=>'[local]','directory'=>true,'symlink'=>false],['name'=>'secret','directory'=>true,'symlink'=>true],['name'=>'../x','directory'=>true,'symlink'=>false]])===['directories'=>[['name'=>'[local]','category'=>true]],'truncated'=>false],
 P::directories(array_fill(0,101,['name'=>'test','directory'=>true,'symlink'=>false]))['truncated']===true,
];
foreach($checks as $i=>$c)if(!$c)throw new RuntimeException('check failed: '.$i);
echo 'PASS '.count($checks)." game-profile policy checks\n";
