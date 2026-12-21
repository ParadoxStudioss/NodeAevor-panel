<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

final class LifecyclePolicy
{
    private const EVENTS = ['provision_reserved','reinstall_reserved','dispatch_acknowledged','dispatch_uncertain','callback_success','callback_failure','manual_status'];
    private const STATES = [null,'installing','install_failed','reinstall_failed','suspended','restoring_backup'];
    public static function entry(string $event, ?string $before, ?string $after): array
    {
        if (!in_array($event,self::EVENTS,true) || !in_array($before,self::STATES,true) || !in_array($after,self::STATES,true)) throw new \InvalidArgumentException('Unsupported lifecycle event.');
        return ['event'=>$event,'before_status'=>$before,'after_status'=>$after];
    }
    public static function callbackStatus(?string $current,bool $successful,bool $reinstall): ?string
    {
        // Never allow an installation callback to undo suspension or an active restore.
        if (in_array($current,['suspended','restoring_backup'],true)) return $current;
        return $successful ? null : ($reinstall ? 'reinstall_failed' : 'install_failed');
    }
}
