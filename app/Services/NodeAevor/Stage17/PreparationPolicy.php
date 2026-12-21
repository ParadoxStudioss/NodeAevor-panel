<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;

/** Snapshot-only preparation receipts are not installation or live health evidence. */
final class PreparationPolicy
{
    public static function attempt(string $id):bool{return preg_match('/^[a-f0-9]{32}$/D',$id)===1;}
    public static function digest(mixed $value):bool{return is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1;}
    public static function project(array $body,object $row,int $now,bool $admission=false):array {
        foreach(['attempt','plan_digest','server_uuid'] as $k)if(($body[$k]??null)!==$row->$k)throw new \InvalidArgumentException('Preparation identity mismatch.');
        if($admission){
            if(($body['state']??null)!=='preparing'||($body['live_installation']??null)!==false)throw new \InvalidArgumentException('Invalid preparation acknowledgement.');
            return ['state'=>'preparing'];
        }
        $state=$body['state']??null;$observed=$body['observed_at']??null;
        if(!in_array($state,['preparing','aborted','snapshot_ready'],true)||!is_int($observed)||$observed<(int)$row->created_at-300||$observed>$now+300||($row->observed_at!==null&&$observed<(int)$row->observed_at))throw new \InvalidArgumentException('Invalid or stale preparation observation.');
        if(in_array($row->state,['aborted','snapshot_ready'],true)&&$state!==$row->state)throw new \InvalidArgumentException('Terminal preparation cannot regress.');
        $out=['state'=>$state,'observed_at'=>$observed,'archive_sha256'=>null,'inventory_sha256'=>null,'archive_bytes'=>null];
        if($state==='snapshot_ready'){
            if(!self::digest($body['archive_sha256']??null)||!self::digest($body['inventory_sha256']??null)||!is_int($body['archive_bytes']??null)||$body['archive_bytes']<1||$body['archive_bytes']>22*1024**3)throw new \InvalidArgumentException('Invalid snapshot commitment.');
            foreach(['archive_sha256','inventory_sha256','archive_bytes'] as $k)$out[$k]=$body[$k];
            if($row->state==='snapshot_ready'&&($out['archive_sha256']!==$row->archive_sha256||$out['inventory_sha256']!==$row->inventory_sha256||$out['archive_bytes']!==(int)$row->archive_bytes))throw new \InvalidArgumentException('Snapshot commitment changed.');
        }elseif(isset($body['archive_sha256'])||isset($body['inventory_sha256'])||isset($body['archive_bytes']))throw new \InvalidArgumentException('Unexpected archive evidence.');
        return $out;
    }
}
