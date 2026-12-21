<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;

/** An untrusted game-provided aggregate, never authenticated player identity or proof of health. */
final class PlayerStatus
{
    public static function project(mixed $raw,int $now):array
    {
        $unknown=['state'=>'unknown','counts'=>null,'observed_at'=>null];
        if(!is_array($raw)||($raw['capability']??null)!=='nodeaevor.minecraft.status.v1'||($raw['state']??null)!=='observed')return $unknown;
        $at=$raw['observed_at']??null;$c=$raw['counts']??null;
        if(!is_int($at)||$at<$now-30||$at>$now+5||!is_array($c))return $unknown;
        foreach(['online','max','protocol'] as $k)if(!is_int($c[$k]??null)||$c[$k]<0)return $unknown;
        if($c['online']>$c['max']||$c['max']>100000||$c['protocol']>2147483647)return $unknown;
        return ['state'=>'observed','counts'=>array_intersect_key($c,array_flip(['online','max','protocol'])),'observed_at'=>$at];
    }
}
