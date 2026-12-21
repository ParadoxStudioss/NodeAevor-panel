<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\ClientAssets;

final class WorkspaceDirectoryController extends Controller
{
    /** A deployment diagnostics surface, not a feature enablement or authorization bypass. */
    public function __invoke(Request $request): \Illuminate\View\View
    {
        $items = [
            ['Game toolkits', 'stage18.game_toolkits', 'NODEAEVOR_GAME_TOOLKITS', null, 'Operator-reviewed exact egg digest and configuration paths; owner file access.'],
            ['MCP integrations', 'stage18.mcp', 'NODEAEVOR_MCP', 'admin.nodeaevor.mcp', 'HTTPS, designated owner, tracked sessions, scoped staff credentials and explicit human power review.'],
            ['Access roles', 'sessions.enabled', 'NODEAEVOR_TRACKED_SESSIONS', 'admin.nodeaevor.roles', 'Designated owner, MFA, tracked login and completed migrations.'],
            ['Fleet monitoring', 'stage11.enabled', 'NODEAEVOR_MONITORING', 'nodeaevor.staff.monitoring', 'Tracked MFA, scoped metrics grants, scheduler and queue; fork Wings for host telemetry.'],
            ['Infrastructure topology', 'stage10.topology', 'NODEAEVOR_TOPOLOGY', 'admin.nodeaevor.infrastructure', 'Designated owner and migrations; execution has separate guards.'],
            ['Staff inventory', 'stage09.staff_overview', 'NODEAEVOR_STAFF_OVERVIEW', 'nodeaevor.staff.overview', 'Tracked MFA and scoped dashboard grant.'],
            ['Branding studio', 'stage09.branding_studio', 'NODEAEVOR_BRANDING_STUDIO', 'admin.nodeaevor.brand', 'Designated owner and tracked MFA.'],
            ['Staff accounts', 'stage09.admin_operations', 'NODEAEVOR_ADMIN_OPERATIONS', 'admin.nodeaevor.staff-accounts', 'Designated owner; sensitive changes require step-up.'],
            ['Administrative operations', 'stage09.admin_operations', 'NODEAEVOR_ADMIN_OPERATIONS', 'admin.nodeaevor.operations', 'Owner review, tracked MFA and migrations.'],
            ['Module manager', 'stage09.module_manager', 'NODEAEVOR_MODULE_MANAGER', 'admin.nodeaevor.modules', 'Owner approval; signed catalog required for imports.'],
            ['Provisioning templates', 'stage09.templates_enabled', 'NODEAEVOR_TEMPLATES', 'admin.nodeaevor.templates', 'Owner, tracked MFA and migrations.'],
            ['Settings history', 'stage09.settings_audit', 'NODEAEVOR_SETTINGS_AUDIT', 'admin.nodeaevor.settings-history', 'Owner, tracked MFA and migrations.'],
            ['Communications', 'stage13.enabled', 'NODEAEVOR_COMMUNICATIONS', 'admin.nodeaevor.communications', 'Owner and tracked MFA; configure destinations separately.'],
            ['Incident management', 'stage14.enabled', 'NODEAEVOR_INCIDENTS', 'nodeaevor.staff.incidents', 'Monitoring, tracked MFA and incident grants; queue and scheduler.'],
            ['Public status', 'stage15.enabled', 'NODEAEVOR_PUBLIC_STATUS', 'admin.nodeaevor.public-status', 'Owner review of visibility and status publication.'],
            ['Customer groups', 'roles.customer_groups', 'NODEAEVOR_CUSTOMER_GROUPS', 'admin.nodeaevor.roles', 'Tracked owner session and scope review.'],
            ['Console snapshots', 'stage06.console_snapshots', 'NODEAEVOR_CONSOLE_SNAPSHOTS', null, 'Server-owner console permissions; encrypted snapshot migration and retention scheduler.'],
            ['File history', 'stage07.file_history', 'NODEAEVOR_FILE_HISTORY', null, 'Server-owner guarded saves and retention migration.'],
            ['Minecraft plans', 'stage16.enabled', 'NODEAEVOR_MINECRAFT_PLANS', null, 'Reviewed egg registry and provider credentials where required.'],
        ];
        return view('admin.nodeaevor.workspaces', ['items'=>$items,'clientReady'=>ClientAssets::ready(public_path('assets')),'gates'=>\Pterodactyl\Services\NodeAevor\FeatureGates::inventory()]);
    }
}
