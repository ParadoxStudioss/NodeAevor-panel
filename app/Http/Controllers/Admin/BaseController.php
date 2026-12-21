<?php

namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\View\View;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Helpers\SoftwareVersionService;

class BaseController extends Controller
{
    /**
     * BaseController constructor.
     */
    public function __construct(private SoftwareVersionService $version)
    {
    }

    /**
     * Return the admin index view.
     */
    public function index(): View
    {
        $counts = [
            'Users' => \Pterodactyl\Models\User::query()->count(),
            'Servers' => \Pterodactyl\Models\Server::query()->count(),
            'Nodes' => \Pterodactyl\Models\Node::query()->count(),
            'Installing' => \Pterodactyl\Models\Server::query()->where('status', \Pterodactyl\Models\Server::STATUS_INSTALLING)->count(),
            'Install failures' => \Pterodactyl\Models\Server::query()->whereIn('status', [\Pterodactyl\Models\Server::STATUS_INSTALL_FAILED, \Pterodactyl\Models\Server::STATUS_REINSTALL_FAILED])->count(),
            'Suspended' => \Pterodactyl\Models\Server::query()->where('status', \Pterodactyl\Models\Server::STATUS_SUSPENDED)->count(),
        ];
        $inventoryModule = null;
        if (config('nodeaevor.stage09.module_manager') && !config('nodeaevor.stage09.module_safe_mode')) {
            $module = app(\Pterodactyl\Services\NodeAevor\Stage09\AdminDocumentStore::class)->read('modules');
            $inventoryModule = \Pterodactyl\Services\NodeAevor\Stage09\ModuleLifecycle::widget($module['payload'],false,true,$counts);
            if (($inventoryModule['action'] ?? null) === 'admin.nodeaevor.modules.inventory') {
                $actor = request()->user();
                $allowed = $actor && $actor->use_totp && app(\Pterodactyl\Services\NodeAevor\SessionRegistry::class)->current(request(), $actor);
                if ($allowed) {
                    try { app(\Pterodactyl\Services\NodeAevor\Permissions\RoleStore::class)->assertOwner($actor->id); }
                    catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException) { $allowed = false; }
                }
                if (!$allowed) $inventoryModule = null;
            }
        }
        return view('admin.index', ['version' => $this->version, 'counts' => $counts, 'inventoryModule' => $inventoryModule]);
    }
}
