<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;

/** Never serialize secrets such as rcon.password or management-server-secret. */
final class PropertiesPolicy
{
    public const KEYS=['difficulty','gamemode','max-players','view-distance','simulation-distance','pvp','hardcore','allow-flight','spawn-protection','white-list','enforce-whitelist','level-name'];
    public static function valid(string $key,mixed $v):bool {
        if(!is_string($v)||strlen($v)>64)return false;
        return match($key){'difficulty'=>in_array($v,['peaceful','easy','normal','hard'],true),'gamemode'=>in_array($v,['survival','creative','adventure','spectator'],true),'max-players'=>ctype_digit($v)&&(int)$v>=1&&(int)$v<=1000,'view-distance','simulation-distance'=>ctype_digit($v)&&(int)$v>=2&&(int)$v<=32,'spawn-protection'=>ctype_digit($v)&&(int)$v<=128,'pvp','hardcore','allow-flight','white-list','enforce-whitelist'=>in_array($v,['true','false'],true),'level-name'=>preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/D',$v)===1,default=>false};
    }
    public static function edits(mixed $edits):array {
        if(!is_array($edits)||!$edits||count($edits)>count(self::KEYS))throw new \InvalidArgumentException('Select supported gameplay properties.');
        foreach($edits as $key=>$v)if(!is_string($key)||!self::valid($key,$v))throw new \InvalidArgumentException('Unsupported gameplay property or value.');ksort($edits,SORT_STRING);return $edits;
    }
    public static function inspect(string $raw):array {
        if(strlen($raw)>65536||!preg_match('//u',$raw)||preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$raw))throw new \InvalidArgumentException('Unsupported properties encoding or size.');
        $seen=[];$values=[];
        foreach(preg_split('/\r\n|\n|\r/',$raw) as $line){if(trim($line)===''||in_array(ltrim($line)[0],['#','!'],true))continue;if(str_ends_with($line,'\\')||!str_contains($line,'='))throw new \InvalidArgumentException('Unsupported properties syntax.');[$key,$value]=explode('=',$line,2);if(!preg_match('/^[A-Za-z0-9_.-]+$/D',$key)||isset($seen[$key]))throw new \InvalidArgumentException('Ambiguous properties key.');$seen[$key]=true;if(in_array($key,self::KEYS,true))$values[$key]=self::valid($key,$value)?$value:null;}
        return ['sha256'=>hash('sha256',$raw),'values'=>$values,'supported'=>self::KEYS];
    }
}
