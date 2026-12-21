<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;

/** Fixed Java vanilla command namespace; no free-form arguments or RCON exposure. */
final class PlayerCommands
{
    public static function compile(string $action,?string $player):string
    {
        $prefix=match($action){'list'=>'minecraft:list','ban-list'=>'minecraft:banlist players','whitelist-list'=>'minecraft:whitelist list','ban'=>'minecraft:ban','pardon'=>'minecraft:pardon','kick'=>'minecraft:kick','whitelist-add'=>'minecraft:whitelist add','whitelist-remove'=>'minecraft:whitelist remove','op'=>'minecraft:op','deop'=>'minecraft:deop',default=>throw new \InvalidArgumentException('Unsupported player action.')};
        if(in_array($action,['list','ban-list','whitelist-list'],true)){
            if($player!==null&&$player!=='')throw new \InvalidArgumentException('Unexpected player argument.');return $prefix;
        }
        if(!is_string($player)||!preg_match('/^[A-Za-z0-9_]{3,16}$/D',$player))throw new \InvalidArgumentException('Exact Java player name required.');
        return $prefix.' '.$player;
    }
}
