<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;

/** A detached candidate receipt is not a live authorization. This separate
 * operator signature binds a full staged volume to an exact node backup. */
final class LiveCutoverPolicy
{
    public const ACTIVE=['dispatching','unknown','reserved','swap_pending','candidate_active','booting','rollback_pending','review_required','finalization_pending'];
    public const TERMINAL=['healthy','rolled_back','aborted'];
    public static function attestation(string $raw,string $key,int $now):array {
        if(strlen($raw)>8192||!PreparationPolicy::digest($key))throw new \InvalidArgumentException('Invalid live review key or envelope.');
        $outer=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($outer)||count($outer)!==2||!is_string($outer['body']??null)||!PreparationPolicy::digest($outer['hmac_sha256']??null))throw new \InvalidArgumentException('Invalid live review envelope.');
        $body=base64_decode($outer['body'],true);
        if($body===false||!hash_equals(hash_hmac('sha256',$body,hex2bin($key)),$outer['hmac_sha256']))throw new \InvalidArgumentException('Invalid live review signature.');
        $r=json_decode($body,true,8,JSON_THROW_ON_ERROR);
        if(!is_array($r)||count($r)!==10||($r['schema']??null)!==1||!in_array($r['purpose']??null,['live-cutover-stage-v1','live-cutover-stage-v2-config-only'],true)||!is_string($r['server_uuid']??null)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$r['server_uuid'])||!is_int($r['issued']??null)||!is_int($r['expires']??null)||$r['issued']>$now||$r['expires']<=$now||$r['expires']>$r['issued']+300)throw new \InvalidArgumentException('Live review expired or invalid.');
        foreach(['attempt','preparation'] as $k)if(!is_string($r[$k]??null)||!PreparationPolicy::attempt($r[$k]))throw new \InvalidArgumentException('Invalid live attempt.');
        foreach(['plan_digest','before','after'] as $k)if(!PreparationPolicy::digest($r[$k]??null))throw new \InvalidArgumentException('Invalid live inventory.');
        if(($r['before']===$r['after'])!==($r['purpose']==='live-cutover-stage-v2-config-only')||$r['attempt']===$r['preparation'])throw new \InvalidArgumentException('Invalid live review identity.');return $r;
    }
    public static function runtime(array $contract):array {
        $current=$contract['current']??[];$target=$contract['target']??[];$image=$contract['runtime']['image']??null;$game=$current['game']??null;
        // Never start a changed game/version or Java image under stale Panel
        // configuration. Cross-family and runtime changes need a two-party config journal.
        if(!in_array($contract['action']??null,['content-install','content-update','content-remove','modpack-switch','world-import','properties-update','world-export'],true)||!in_array($current['family']??null,['vanilla','paper','purpur','fabric','quilt','forge','neoforge'],true)||($target['family']??null)!==$current['family']||($target['game']??null)!==$game||!is_string($game)||!preg_match('/^[0-9]+(?:\.[0-9]+){1,3}$/D',$game)||!is_string($image)||$image!==($current['image']??null)||!preg_match('~^[a-z0-9][a-z0-9./:_-]{0,200}@sha256:[a-f0-9]{64}$~D',$image))throw new \InvalidArgumentException('Live cutover currently requires the unchanged exact game, family and immutable image.');
        return ['game'=>$game,'image'=>$image];
    }
    public static function projection(array $body,object $row,int $now):array {
        foreach(['attempt','preparation','plan_digest','server_uuid','before','after','game','image'] as $k)if(($body[$k]??null)!==$row->$k)throw new \InvalidArgumentException('Live cutover binding mismatch.');
        $patch=$row->runtime_patch??null;$target=$body['target_configuration_sha256']??null;
        if($patch!==null){if(($body['runtime_patch']??null)!==json_decode($patch,true,8,JSON_THROW_ON_ERROR)||!PreparationPolicy::digest($target)||$target===($body['configuration_sha256']??null)||(($row->target_configuration_sha256??null)!==null&&$row->target_configuration_sha256!==$target))throw new \InvalidArgumentException('Runtime receipt mismatch.');}elseif($target!==null||isset($body['runtime_patch']))throw new \InvalidArgumentException('Unexpected runtime receipt.');
        $phase=$body['phase']??null;$fenced=$body['fenced']??null;$observed=$body['observed_at']??null;$configuration=$body['configuration_sha256']??null;
        if(!is_bool($fenced)||(!$fenced&&!in_array($phase,self::TERMINAL,true))||!in_array($phase,array_merge(array_slice(self::ACTIVE,2,6),self::TERMINAL),true)||!is_int($observed)||$observed<(int)$row->created_at-300||$observed>$now+300||($row->observed_at!==null&&$observed<(int)$row->observed_at)||!PreparationPolicy::digest($configuration)||($row->configuration_sha256!==null&&!hash_equals($row->configuration_sha256,$configuration)))throw new \InvalidArgumentException('Invalid live receipt.');
        if($patch!==null){$intent=$row->runtime_intent??null;if(($phase==='healthy'&&!$fenced&&$intent!=='commit')||($intent==='commit'&&$phase!=='healthy')||($intent==='rollback'&&$phase==='healthy'&&!$fenced))throw new \InvalidArgumentException('Runtime finalization intent mismatch.');}
        if(in_array($row->state,self::TERMINAL,true)&&($phase!==$row->state||$fenced))throw new \InvalidArgumentException('Terminal cutover cannot regress.');
        // Observations may skip intermediate phases, but may not move backwards.
        $allowed=['reserved'=>['reserved','swap_pending','candidate_active','booting','review_required','rollback_pending','healthy','rolled_back','aborted'],'swap_pending'=>['swap_pending','candidate_active','booting','review_required','rollback_pending','healthy','rolled_back','aborted'],'candidate_active'=>['candidate_active','booting','review_required','rollback_pending','healthy','rolled_back'],'booting'=>['booting','review_required','rollback_pending','healthy','rolled_back'],'review_required'=>['review_required','rollback_pending','rolled_back'],'rollback_pending'=>['rollback_pending','rolled_back']];
        $previous=$row->daemon_phase??$row->state; if(in_array($previous,self::TERMINAL,true)&&$phase!==$previous&&!($previous==='healthy'&&$patch!==null&&($row->runtime_intent??null)==='rollback'&&in_array($phase,['rollback_pending','rolled_back'],true)))throw new \InvalidArgumentException('Terminal daemon phase cannot regress.');
        if(isset($allowed[$previous])&&!in_array($phase,$allowed[$previous],true))throw new \InvalidArgumentException('Live phase regression.');
        return ['state'=>$fenced&&in_array($phase,self::TERMINAL,true)?'finalization_pending':$phase,'daemon_phase'=>$phase,'observed_at'=>$observed,'configuration_sha256'=>$configuration]+($patch!==null?['target_configuration_sha256'=>$target]:[]);
    }
}
