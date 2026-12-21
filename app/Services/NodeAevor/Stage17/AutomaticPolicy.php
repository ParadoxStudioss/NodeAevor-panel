<?php
declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;
final class AutomaticPolicy {
    /** One exact reviewed plan, one explicit maintenance window; no floating or unattended new approvals. */
    public static function registration(mixed $row,int $now):array {
        if(!is_array($row)||array_diff(array_keys($row),['plan','until','confirm_isolated','previous'])||!is_string($row['plan']??null)||!PreparationPolicy::attempt($row['plan'])||($row['confirm_isolated']??null)!==true||!is_int($row['until']??null)||$row['until']<=$now||$row['until']>$now+3600||isset($row['previous'])&&(!is_string($row['previous'])||!PreparationPolicy::attempt($row['previous'])))throw new \InvalidArgumentException('Exact approved plan and maintenance window required.');return $row;
    }
    public static function contract(array $contract,array $policy):void {
        $action=$contract['action']??null;
        if(!in_array($action,['version','java-change','content-install','content-update','content-remove','modpack-switch'],true)||($contract['current']['family']??null)!==($contract['target']['family']??null))throw new \InvalidArgumentException('Unsupported automatic action.');
        if(in_array($action,['version','java-change'],true)){if(($contract['target']['kind']??null)!=='server')throw new \InvalidArgumentException('Automatic loader execution requires separate runtime output review.');RuntimeTransition::derive($contract);}else LiveCutoverPolicy::runtime($contract);
        if(($action==='content-update')!==isset($policy['previous']))throw new \InvalidArgumentException('Exact prior managed candidate required for content update.');
    }
    public static function envelope(array $contract,array $policy,string $uuid,string $preparation,string $attempt,string $inventory,string $key,int $now):array {
        self::contract($contract,$policy);if(!PreparationPolicy::attempt($preparation)||!PreparationPolicy::attempt($attempt)||$attempt===$preparation||!PreparationPolicy::digest($inventory)||!PreparationPolicy::digest($key)||($contract['expires']??0)<=$now||$policy['until']<=$now)throw new \InvalidArgumentException('Invalid automatic stage identity.');
        $body=json_encode(['schema'=>1,'purpose'=>'automatic-stage-v1','server_uuid'=>$uuid,'preparation'=>$preparation,'attempt'=>$attempt,'inventory_sha256'=>$inventory,'issued'=>$now,'expires'=>min($now+300,$policy['until'],$contract['expires']),'previous'=>$policy['previous']??null,'contract'=>$contract],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        return ['body'=>base64_encode($body),'hmac_sha256'=>hash_hmac('sha256',$body,hex2bin($key))];
    }
}
