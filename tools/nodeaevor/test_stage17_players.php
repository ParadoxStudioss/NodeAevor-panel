<?php
require __DIR__.'/../../app/Services/NodeAevor/Stage17/PlayerCommands.php';
use Pterodactyl\Services\NodeAevor\Stage17\PlayerCommands as P;
$n=0;foreach(['list'=>['','minecraft:list'],'ban-list'=>['','minecraft:banlist players'],'whitelist-list'=>['','minecraft:whitelist list'],'op'=>['Player_1','minecraft:op Player_1'],'deop'=>['Player_1','minecraft:deop Player_1'],'whitelist-add'=>['Bob','minecraft:whitelist add Bob'],'ban'=>['Bob','minecraft:ban Bob'],'pardon'=>['Bob','minecraft:pardon Bob'],'kick'=>['Bob','minecraft:kick Bob']] as $a=>[$p,$expect]){if(P::compile($a,$p)!==$expect)throw new RuntimeException();$n++;}
foreach([['ban','@a'],['op',"Bob\nstop"],['kick','Bob hi'],['list','Bob'],['stop',null],['ban','xx'],['ban',str_repeat('a',17)]] as [$a,$p]){try{P::compile($a,$p);throw new RuntimeException();}catch(InvalidArgumentException $e){$n++;}}
echo "$n player command policy checks passed\n";
