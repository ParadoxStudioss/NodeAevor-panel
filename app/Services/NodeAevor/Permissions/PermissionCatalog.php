<?php

namespace Pterodactyl\Services\NodeAevor\Permissions;

/** Versioned infrastructure permission vocabulary. Not wired to routes until cutover is verified. */
final class PermissionCatalog
{
    public const VERSION = 1;
    private const SERVER = ['location_id', 'node_id', 'server_id', 'customer_group_id'];
    private const NODE = ['location_id', 'node_id'];
    private const LOCATION = ['location_id'];
    private const CUSTOMER = ['customer_group_id', 'user_id'];
    private const FILE = ['location_id', 'node_id', 'server_id', 'customer_group_id', 'path_prefix'];

    /** Each action has an explicit target identity and permitted scope dimensions. */
    public static function actions(): array
    {
        $actions = [];
        $add = static function (array $names, array $required, array $scope, bool $ownerOnly = false) use (&$actions): void {
            foreach ($names as $name) {
                if (isset($actions[$name])) { throw new \LogicException('Duplicate permission: ' . $name); }
                $actions[$name] = ['required' => $required, 'scope' => $scope, 'owner_only' => $ownerOnly];
            }
        };
        $add(['locations.read', 'locations.update', 'locations.delete'], ['location_id'], self::LOCATION);
        $add(['locations.create', 'dashboard.read', 'settings.read', 'settings.update', 'settings.mail.test',
            'roles.read', 'roles.create', 'roles.update', 'roles.delete', 'roles.assign', 'audit.read', 'audit.export',
            'branding.read', 'branding.update', 'branding.publish', 'modules.read', 'modules.configure',
            'announcements.read', 'announcements.publish', 'status.read', 'status.publish', 'billing.read', 'billing.manage',
            'database_hosts.read', 'database_hosts.manage', 'eggs.read', 'eggs.manage', 'nests.read', 'nests.manage',
            'mounts.read', 'mounts.manage', 'webhooks.read', 'webhooks.configure', 'webhooks.test', 'automation.templates.read',
            'automation.templates.manage', 'updates.read', 'api_tokens.read', 'api_tokens.create', 'api_tokens.revoke',
            'security.events.read', 'support.grants.read', 'support.grants.create', 'support.grants.revoke', 'integrations.read',
            'integrations.configure'], [], []);
        $add(['ownership.transfer', 'roles.cutover', 'secrets.read', 'modules.install', 'modules.update',
            'updates.install', 'updates.rollback', 'security.policy.update'], [], [], true);
        $add(['nodes.create'], ['location_id'], self::LOCATION);
        $add(['nodes.read', 'nodes.update', 'nodes.delete', 'nodes.metrics.read', 'nodes.maintenance.manage',
            'nodes.allocations.read', 'nodes.allocations.manage', 'nodes.incidents.read', 'nodes.incidents.manage',
            'nodes.status.publish'], ['node_id'], self::NODE);
        $add(['nodes.credentials.read', 'nodes.credentials.rotate'], ['node_id'], self::NODE, true);
        $add(['users.read', 'users.update', 'users.delete', 'users.suspend', 'users.security.read'], ['user_id'], self::CUSTOMER);
        $add(['users.create', 'customer_groups.read', 'customer_groups.manage'], ['customer_group_id'], ['customer_group_id']);
        $add(['servers.create'], ['node_id', 'customer_group_id'], ['location_id', 'node_id', 'customer_group_id']);
        $add(['servers.read', 'servers.metrics.read', 'servers.update', 'servers.delete', 'servers.power',
            'servers.console.read', 'servers.console.command', 'servers.reinstall', 'servers.transfer', 'servers.clone',
            'servers.suspend', 'servers.startup.read', 'servers.startup.update', 'servers.mounts.manage',
            'servers.allocations.read', 'servers.allocations.manage', 'servers.databases.read', 'servers.databases.manage',
            'servers.databases.credentials.rotate', 'servers.backups.read', 'servers.backups.create', 'servers.backups.restore',
            'servers.backups.delete', 'servers.backups.download', 'servers.schedules.read', 'servers.schedules.manage',
            'servers.automation.run', 'servers.automation.manage', 'servers.mods.manage', 'servers.players.read',
            'servers.players.manage', 'servers.dns.read', 'servers.dns.manage', 'servers.quotas.manage', 'servers.subusers.read',
            'servers.subusers.manage', 'servers.incidents.read', 'servers.incidents.manage', 'servers.activity.read',
            'servers.sftp.grant', 'servers.announcements.publish', 'servers.maintenance.manage'], ['server_id'], self::SERVER);
        $add(['servers.databases.credentials.read'], ['server_id'], self::SERVER, true);
        $add(['servers.files.read', 'servers.files.write', 'servers.files.delete', 'servers.files.upload',
            'servers.files.download', 'servers.files.permissions'], ['server_id', 'path'], self::FILE);
        ksort($actions, SORT_STRING);
        return $actions;
    }

    /** Templates contain action names only: never implicitly global, and never assignable Owner. */
    public static function templates(): array
    {
        return [
            'owner' => ['assignable' => false, 'actions' => []],
            'infrastructure' => ['assignable' => true, 'actions' => ['locations.read','nodes.read','nodes.metrics.read','nodes.maintenance.manage','nodes.allocations.read','nodes.allocations.manage','servers.read','servers.metrics.read','servers.create','servers.update','servers.transfer','servers.maintenance.manage']],
            'node_operator' => ['assignable' => true, 'actions' => ['nodes.read','nodes.metrics.read','nodes.maintenance.manage','nodes.allocations.read','servers.read','servers.metrics.read','servers.power','servers.incidents.read']],
            'support' => ['assignable' => true, 'actions' => ['users.read','servers.read','servers.metrics.read','servers.activity.read','servers.incidents.read','servers.power','support.grants.read']],
            'auditor' => ['assignable' => true, 'actions' => ['audit.read','audit.export','security.events.read','roles.read','nodes.read','servers.read']],
            'read_only' => ['assignable' => true, 'actions' => ['dashboard.read','locations.read','nodes.read','nodes.metrics.read','servers.read','servers.metrics.read','status.read']],
            'customer' => ['assignable' => true, 'actions' => []],
            'billing' => ['assignable' => true, 'actions' => ['billing.read','billing.manage','customer_groups.read']],
        ];
    }
}
