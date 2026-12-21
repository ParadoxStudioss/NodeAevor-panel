<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage08;

/** Stock adapter admission; unsupported registered-policy effects fail closed. */
final class WorkflowDispatchPolicy
{
    public static function permission(array $node): ?string
    {
        return match($node['kind']) {
            'command' => 'control.console',
            'power' => 'control.' . $node['config']['signal'],
            'backup' => 'backup.create',
            'condition' => 'websocket.connect',
            default => null,
        };
    }
    public static function assertSupported(WorkflowDefinition $definition, string $server, callable $can): void
    {
        foreach ($definition->exportPrivate()['nodes'] as $node) {
            if ($node['kind'] === 'delay') { continue; }
            $permission = self::permission($node);
            if ($permission === null || ($node['config']['server'] ?? null) !== $server || !$can($permission)) {
                throw new \InvalidArgumentException('A workflow effect is not registered, scoped or authorized.');
            }
        }
    }
    /** Returns the lane for a remote effect; same-server effects are always serialized. */
    public static function lane(array $node,string $origin): string
    {
        return $node['config']['server']??$origin;
    }
    /** Select one ready effect per unoccupied server lane, up to the configured bound. */
    public static function readyLanes(array $states,array $nodes,string $origin,int $max=4):array
    {
        $lanes=[];$ready=[];
        foreach($states as $id=>$state){if($state['state']==='claimed'){$lanes[self::lane($nodes[$id],$origin)]=true;}}
        foreach($states as $id=>$state){
            if(count($lanes)>=$max){break;}
            if($state['state']!=='ready'){continue;}
            $lane=self::lane($nodes[$id],$origin);if(isset($lanes[$lane])){continue;}
            $lanes[$lane]=true;$ready[]=$id;
        }
        return $ready;
    }
    public static function registered(array $node):bool
    {
        return in_array($node['kind'],['http','notification','maintenance','update_request'],true);
    }
    public static function authorizeDefinition(WorkflowDefinition $definition,string $origin,callable $can,array $cross,array $registry):array
    {
        $targets=[$origin=>true];
        foreach($definition->exportPrivate()['nodes'] as $node){
            if($node['kind']==='delay'){continue;}
            $target=self::lane($node,$origin);$targets[$target]=true;
            if($target!==$origin&&(!in_array($target,$cross[$origin]??[],true)||!$can($origin,'workflow.cross-server')||!$can($target,'workflow.cross-server')||!$can($target,'schedule.update'))){throw new \InvalidArgumentException('Cross-server workflow grant missing.');}
            $permission=self::permission($node)??(self::registered($node)?'workflow.registered':null);
            if($permission===null||!$can($target,$permission)){throw new \InvalidArgumentException('Workflow effect denied.');}
            if(self::registered($node)){RegisteredWorkflowActions::lookup($registry,$target,$node);}
            if($node['kind']==='update_request'&&(!$can($target,'backup.create')||!$can($target,'backup.delete'))){throw new \InvalidArgumentException('Update request requires locked-backup authority.');}
        }
        if(count($targets)>4){throw new \InvalidArgumentException('Workflow server limit exceeded.');}
        return array_keys($targets);
    }
    /** A revoked observer must not erase the reservation of an already dispatched effect. */
    public static function authorizationOutcome(bool $authorized, bool $dispatched): ?string
    {
        return $authorized ? null : ($dispatched ? 'unknown' : 'denied');
    }

    public static function condition(array $config, ?string $observed): string
    {
        if (!in_array($observed,['offline','starting','running','stopping'],true)) { return 'unknown'; }
        $matches = $observed === $config['value'];
        return ($config['operator'] === 'eq' ? $matches : !$matches) ? 'true' : 'false';
    }
    public static function backupOutcome(?array $backup): ?string
    {
        if ($backup === null) { return 'unknown'; }
        if ($backup['completed_at'] === null) { return null; }
        return $backup['successful'] ? (is_string($backup['checksum'] ?? null) && preg_match('/\A(?:sha1:[a-f0-9]{40}|sha256:[a-f0-9]{64})\z/iD', $backup['checksum']) === 1 ? 'success' : 'unknown') : 'failure';
    }
}
