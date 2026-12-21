<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;

final class OfflineReceipt
{
    public static function decode(string $raw,string $key,int $now):array
    {
        $reject=static function(bool $ok):void{if(!$ok)throw new \InvalidArgumentException('Invalid offline progress receipt.');};
        $reject(strlen($raw)<=4096 && preg_match('/^[a-f0-9]{64}$/D',$key)===1);
        $outer=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        $reject(is_array($outer)&&count($outer)===2&&is_string($outer['body']??null)&&is_string($outer['hmac_sha256']??null));
        $body=base64_decode($outer['body'],true);
        $reject(is_string($body)&&hash_equals(hash_hmac('sha256',$body,hex2bin($key)),$outer['hmac_sha256']));
        $r=json_decode($body,true,8,JSON_THROW_ON_ERROR);
        $keys=['schema','purpose','nonce','server_uuid','plan_digest','snapshot_sha256','candidate_sha256','phase','observed','health','live_dispatch'];
        $reject(is_array($r)&&count($r)===count($keys)&&!array_diff($keys,array_keys($r)));
        $reject($r['schema']===1&&$r['purpose']==='offline-progress-only'&&$r['live_dispatch']===false);
        $reject(is_int($r['observed'])&&$r['observed']>=$now-900&&$r['observed']<=$now+30);
        $reject(is_string($r['nonce'])&&preg_match('/^[a-f0-9]{32}$/D',$r['nonce'])===1);
        $reject(is_string($r['server_uuid'])&&preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$r['server_uuid'])===1);
        foreach(['plan_digest','snapshot_sha256','candidate_sha256'] as $k)$reject(is_string($r[$k])&&preg_match('/^[a-f0-9]{64}$/D',$r[$k])===1);
        $reject(in_array($r['phase'],['candidate_ready_not_installed','detached_activated_health_unknown','detached_not_activated','detached_rolled_back'],true));
        $reject($r['health']==='unverified'||($r['health']==='isolated_status_verified'&&$r['phase']==='detached_activated_health_unknown'));
        return $r;
    }
    public static function transition(?string $previous,string $next):bool
    {
        return in_array($next,match($previous){null=>['candidate_ready_not_installed','detached_activated_health_unknown','detached_not_activated','detached_rolled_back'],'candidate_ready_not_installed'=>['candidate_ready_not_installed','detached_activated_health_unknown','detached_not_activated','detached_rolled_back'],'detached_activated_health_unknown'=>['detached_activated_health_unknown','detached_rolled_back'],'detached_not_activated'=>['detached_not_activated'],'detached_rolled_back'=>['detached_rolled_back'],default=>[]},true);
    }
}
