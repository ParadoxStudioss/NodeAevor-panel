<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;

/** Operator-pinned offers; callers cannot select an owner, arbitrary node, ports, scripts or limits. */
final class SelfServicePolicy
{
    public static function offer(mixed $raw, int $actor, array $templates, array $limits): array
    {
        if(!is_array($raw)||array_diff(array_keys($raw),['template_id','template_digest','node_id','allocation_ids','allowed_users']))throw new \InvalidArgumentException('Offer unavailable.');
        $id=$raw['template_id']??null;$digest=$raw['template_digest']??null;$node=$raw['node_id']??null;$users=$raw['allowed_users']??null;$ports=$raw['allocation_ids']??null;
        if(!is_string($id)||!preg_match('/\A[a-f0-9]{32}\z/',$id)||!isset($templates[$id])||!is_string($digest)||!preg_match('/\A[a-f0-9]{64}\z/',$digest)||!is_int($node)||$node<1||!is_array($users)||!array_is_list($users)||count($users)>1000||!in_array($actor,$users,true)||!is_array($ports)||!array_is_list($ports)||count($ports)<1||count($ports)>1000)throw new \InvalidArgumentException('Offer unavailable.');
        foreach($ports as $port)if(!is_int($port)||$port<1||$port>4294967295)throw new \InvalidArgumentException('Invalid offer allocation pool.');
        if(count(array_unique($ports))!==count($ports))throw new \InvalidArgumentException('Duplicate allocation.');
        $template=TemplateManifest::normalize($templates[$id]);
        if($template['allocation_limit']!==1)throw new \InvalidArgumentException('Self-service offers require exactly one allocation.');
        if(!hash_equals($digest,TemplateManifest::digest($template)))throw new \InvalidArgumentException('Offer template revision changed.');
        foreach(QuotaPolicy::DIMENSIONS as $key)if(!is_int($limits[$key]??null)||$limits[$key]<1)throw new \InvalidArgumentException('Finite account quotas required.');
        QuotaPolicy::check($limits,[],$template);
        sort($ports,SORT_NUMERIC);
        return ['template'=>$template,'node_id'=>$node,'allocation_ids'=>$ports];
    }

    /** A receipt is historical. Only attach a current state for the same provisioned server, still owned by this account. */
    public static function panelState(object $receipt, ?object $server): string
    {
        if ($receipt->state !== 'acknowledged' || !$server
            || (int) $receipt->server_id !== (int) $server->id
            || (int) $receipt->user_id !== (int) $server->owner_id
            || $server->external_id !== 'na-provision-'.$receipt->id) {
            return 'unknown';
        }

        return match ($server->status) {
            null => 'installed',
            'installing', 'install_failed', 'reinstall_failed', 'restoring_backup', 'suspended' => $server->status,
            default => 'unknown',
        };
    }
}
