<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Admin;
use Pterodactyl\Http\Middleware\Admin\Servers\ServerInstalled;

Route::get('/', [Admin\BaseController::class, 'index'])->name('admin.index');
Route::get('/nodeaevor/mcp', [Admin\McpReviewController::class,'index'])->name('admin.nodeaevor.mcp');
Route::post('/nodeaevor/mcp', [Admin\McpReviewController::class,'review'])->middleware('throttle:5,1')->name('admin.nodeaevor.mcp.review');
Route::get('/nodeaevor/workspaces', Admin\WorkspaceDirectoryController::class)->name('admin.nodeaevor.workspaces');
Route::get('/nodeaevor/public-status',[Admin\PublicStatusAdminController::class,'index'])->middleware('throttle:workspace.read')->name('admin.nodeaevor.public-status');
Route::post('/nodeaevor/public-status',[Admin\PublicStatusAdminController::class,'change'])->middleware('throttle:6,1')->name('admin.nodeaevor.public-status.change');
Route::get('/nodeaevor/communications',[Admin\CommunicationsController::class,'index'])->name('admin.nodeaevor.communications');
foreach(['announcement','destination','test','retry'] as $action) Route::post('/nodeaevor/communications/'.$action,[Admin\CommunicationsController::class,$action])->middleware('throttle:6,1')->name('admin.nodeaevor.communications.'.$action);

Route::get('/nodeaevor/infrastructure',[Admin\InfrastructureController::class,'index'])->middleware('throttle:workspace.read')->name('admin.nodeaevor.infrastructure');
Route::post('/nodeaevor/infrastructure/preview',[Admin\InfrastructureController::class,'preview'])->middleware('throttle:workspace.interactive')->name('admin.nodeaevor.infrastructure.preview');
Route::get('/nodeaevor/infrastructure/groups',[Admin\InfrastructureGroupsController::class,'index'])->name('admin.nodeaevor.groups');
Route::post('/nodeaevor/infrastructure/groups',[Admin\InfrastructureGroupsController::class,'change'])->middleware('throttle:6,1')->name('admin.nodeaevor.groups.change');
Route::post('/nodeaevor/infrastructure/enrollment',Admin\NodeEnrollmentController::class.'@change')->middleware('throttle:6,1')->name('admin.nodeaevor.infrastructure.enrollment');
Route::post('/nodeaevor/infrastructure/execute',[Admin\InfrastructureController::class,'execute'])->middleware('throttle:3,1')->name('admin.nodeaevor.infrastructure.execute');
Route::post('/nodeaevor/infrastructure/cancel',[Admin\InfrastructureController::class,'cancel'])->middleware('throttle:6,1')->name('admin.nodeaevor.infrastructure.cancel');
Route::get('/nodeaevor/settings-history', [Admin\SettingsHistoryController::class, 'index'])->name('admin.nodeaevor.settings-history');
Route::post('/nodeaevor/settings-history/rollback', [Admin\SettingsHistoryController::class, 'rollback'])->middleware('throttle:6,1')->name('admin.nodeaevor.settings-history.rollback');
Route::get('/nodeaevor/templates', [Admin\ProvisioningTemplateController::class, 'index'])->name('admin.nodeaevor.templates');
Route::post('/nodeaevor/templates', [Admin\ProvisioningTemplateController::class, 'change'])->middleware('throttle:6,1')->name('admin.nodeaevor.templates.change');
Route::get('/nodeaevor/modules/inventory', Admin\ModuleInventoryReportController::class)->middleware('throttle:workspace.read')->name('admin.nodeaevor.modules.inventory');
Route::get('/nodeaevor/modules', [Admin\ModuleManagerController::class, 'index'])->name('admin.nodeaevor.modules');
Route::post('/nodeaevor/modules/catalog', [Admin\ModuleManagerController::class, 'importCatalog'])->middleware('throttle:6,1')->name('admin.nodeaevor.modules.catalog');
Route::post('/nodeaevor/modules', [Admin\ModuleManagerController::class, 'change'])->middleware('throttle:6,1')->name('admin.nodeaevor.modules.change');
Route::get('/nodeaevor/clone/{server:id}', [Admin\ServerCloneController::class,'review'])->name('admin.nodeaevor.clone');
Route::post('/nodeaevor/clone/{server:id}/data-plan', [Admin\ServerCloneController::class,'dataPlan'])->middleware('throttle:3,1')->name('admin.nodeaevor.clone.data-plan');
Route::post('/nodeaevor/clone/{server:id}', [Admin\ServerCloneController::class,'create'])->middleware('throttle:3,1')->name('admin.nodeaevor.clone.create');
Route::post('/nodeaevor/egg/{egg:id}/approval', Admin\Nests\EggApprovalController::class)->middleware('throttle:6,1')->name('admin.nodeaevor.egg.approval');
Route::get('/nodeaevor/staff-accounts', [Admin\StaffAccountsController::class, 'index'])->name('admin.nodeaevor.staff-accounts');
Route::post('/nodeaevor/staff-accounts/offboard', [Admin\StaffAccountsController::class, 'offboard'])->middleware('throttle:6,1')->name('admin.nodeaevor.staff-accounts.offboard');
Route::get('/nodeaevor/operations', [Admin\AdminOperationsController::class, 'index'])->name('admin.nodeaevor.operations');
Route::post('/nodeaevor/operations', [Admin\AdminOperationsController::class, 'change'])->middleware('throttle:6,1')->name('admin.nodeaevor.operations.change');
Route::get('/nodeaevor/brand', [Admin\BrandStudioController::class, 'index'])->name('admin.nodeaevor.brand');
Route::post('/nodeaevor/brand/preview', [Admin\BrandStudioController::class, 'livePreview'])->middleware('throttle:workspace.interactive')->name('admin.nodeaevor.brand.preview');
Route::post('/nodeaevor/brand', [Admin\BrandStudioController::class, 'change'])->middleware('throttle:10,1')->name('admin.nodeaevor.brand.change');
Route::get('/nodeaevor/roles', [Admin\RoleWorkspaceController::class, 'index'])->name('admin.nodeaevor.roles');
Route::post('/nodeaevor/roles', [Admin\RoleWorkspaceController::class, 'change'])->middleware('throttle:6,1')->name('admin.nodeaevor.roles.change');
Route::post('/nodeaevor/roles/customer-groups', [Admin\RoleWorkspaceController::class, 'customerGroups'])->middleware('throttle:6,1')->name('admin.nodeaevor.roles.groups');
Route::post('/nodeaevor/roles/preview', [Admin\RoleWorkspaceController::class, 'preview'])->middleware('throttle:workspace.interactive')->name('admin.nodeaevor.roles.preview');
Route::get('/nodeaevor/roles/audit', [Admin\RoleWorkspaceController::class, 'export'])->middleware('throttle:10,1')->name('admin.nodeaevor.roles.audit');

/*
|--------------------------------------------------------------------------
| Location Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/api
|
*/
Route::group(['prefix' => 'api'], function () {
    Route::get('/', [Admin\ApiController::class, 'index'])->name('admin.api.index');
    Route::get('/new', [Admin\ApiController::class, 'create'])->name('admin.api.new');

    Route::post('/new', [Admin\ApiController::class, 'store']);

    Route::delete('/revoke/{identifier}', [Admin\ApiController::class, 'delete'])->name('admin.api.delete');
});

/*
|--------------------------------------------------------------------------
| Location Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/locations
|
*/
Route::group(['prefix' => 'locations'], function () {
    Route::get('/', [Admin\LocationController::class, 'index'])->name('admin.locations');
    Route::get('/view/{location:id}', [Admin\LocationController::class, 'view'])->name('admin.locations.view');

    Route::post('/', [Admin\LocationController::class, 'create']);
    Route::patch('/view/{location:id}', [Admin\LocationController::class, 'update']);
});

/*
|--------------------------------------------------------------------------
| Database Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/databases
|
*/
Route::group(['prefix' => 'databases'], function () {
    Route::get('/', [Admin\DatabaseController::class, 'index'])->name('admin.databases');
    Route::get('/view/{host:id}', [Admin\DatabaseController::class, 'view'])->name('admin.databases.view');

    Route::post('/', [Admin\DatabaseController::class, 'create']);
    Route::post('/view/{host:id}/health', [Admin\DatabaseController::class, 'health'])->middleware('throttle:3,1')->name('admin.databases.health');
    Route::patch('/view/{host:id}', [Admin\DatabaseController::class, 'update']);
    Route::delete('/view/{host:id}', [Admin\DatabaseController::class, 'delete']);
});

/*
|--------------------------------------------------------------------------
| Settings Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/settings
|
*/
Route::group(['prefix' => 'settings'], function () {
    Route::get('/', [Admin\Settings\IndexController::class, 'index'])->name('admin.settings');
    Route::get('/mail', [Admin\Settings\MailController::class, 'index'])->name('admin.settings.mail');
    Route::get('/advanced', [Admin\Settings\AdvancedController::class, 'index'])->name('admin.settings.advanced');

    Route::post('/mail/test', [Admin\Settings\MailController::class, 'test'])->name('admin.settings.mail.test');

    Route::patch('/', [Admin\Settings\IndexController::class, 'update']);
    Route::patch('/mail', [Admin\Settings\MailController::class, 'update']);
    Route::patch('/advanced', [Admin\Settings\AdvancedController::class, 'update']);
});

/*
|--------------------------------------------------------------------------
| User Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/users
|
*/
Route::group(['prefix' => 'users'], function () {
    Route::get('/', [Admin\UserController::class, 'index'])->name('admin.users');
    Route::get('/accounts.json', [Admin\UserController::class, 'json'])->name('admin.users.json');
    Route::get('/new', [Admin\UserController::class, 'create'])->name('admin.users.new');
    Route::get('/view/{user:id}', [Admin\UserController::class, 'view'])->name('admin.users.view');

    Route::post('/new', [Admin\UserController::class, 'store']);

    Route::patch('/view/{user:id}', [Admin\UserController::class, 'update']);
    Route::delete('/view/{user:id}', [Admin\UserController::class, 'delete'])->name('admin.users.delete');
});

/*
|--------------------------------------------------------------------------
| Server Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/servers
|
*/
Route::group(['prefix' => 'servers'], function () {
    Route::get('/', [Admin\Servers\ServerController::class, 'index'])->name('admin.servers');
    Route::get('/new', [Admin\Servers\CreateServerController::class, 'index'])->name('admin.servers.new');
    Route::get('/view/{server:id}', [Admin\Servers\ServerViewController::class, 'index'])->name('admin.servers.view');

    Route::group(['middleware' => [ServerInstalled::class]], function () {
        Route::get('/view/{server:id}/details', [Admin\Servers\ServerViewController::class, 'details'])->name('admin.servers.view.details');
        Route::get('/view/{server:id}/build', [Admin\Servers\ServerViewController::class, 'build'])->name('admin.servers.view.build');
        Route::get('/view/{server:id}/startup', [Admin\Servers\ServerViewController::class, 'startup'])->name('admin.servers.view.startup');
        Route::get('/view/{server:id}/database', [Admin\Servers\ServerViewController::class, 'database'])->name('admin.servers.view.database');
        Route::get('/view/{server:id}/mounts', [Admin\Servers\ServerViewController::class, 'mounts'])->name('admin.servers.view.mounts');
    });

    Route::get('/view/{server:id}/manage', [Admin\Servers\ServerViewController::class, 'manage'])->name('admin.servers.view.manage');
    Route::get('/view/{server:id}/delete', [Admin\Servers\ServerViewController::class, 'delete'])->name('admin.servers.view.delete');

    Route::post('/new', [Admin\Servers\CreateServerController::class, 'store']);
    Route::post('/view/{server:id}/build', [Admin\ServersController::class, 'updateBuild']);
    Route::post('/view/{server:id}/startup', [Admin\ServersController::class, 'saveStartup']);
    Route::post('/view/{server:id}/database', [Admin\ServersController::class, 'newDatabase']);
    Route::post('/view/{server:id}/mounts', [Admin\ServersController::class, 'addMount'])->name('admin.servers.view.mounts.store');
    Route::post('/view/{server:id}/manage/toggle', [Admin\ServersController::class, 'toggleInstall'])->name('admin.servers.view.manage.toggle');
    Route::post('/view/{server:id}/manage/suspension', [Admin\ServersController::class, 'manageSuspension'])->name('admin.servers.view.manage.suspension');
    Route::post('/view/{server:id}/manage/reinstall', [Admin\ServersController::class, 'reinstallServer'])->name('admin.servers.view.manage.reinstall');
    Route::post('/view/{server:id}/manage/transfer', [Admin\Servers\ServerTransferController::class, 'transfer'])->name('admin.servers.view.manage.transfer');
    Route::post('/view/{server:id}/delete', [Admin\ServersController::class, 'delete']);

    Route::patch('/view/{server:id}/details', [Admin\ServersController::class, 'setDetails']);
    Route::patch('/view/{server:id}/database', [Admin\ServersController::class, 'resetDatabasePassword']);

    Route::delete('/view/{server:id}/database/{database:id}/delete', [Admin\ServersController::class, 'deleteDatabase'])->name('admin.servers.view.database.delete');
    Route::delete('/view/{server:id}/mounts/{mount:id}', [Admin\ServersController::class, 'deleteMount'])
        ->name('admin.servers.view.mounts.delete');
});

/*
|--------------------------------------------------------------------------
| Node Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/nodes
|
*/
Route::group(['prefix' => 'nodes'], function () {
    Route::get('/', [Admin\Nodes\NodeController::class, 'index'])->name('admin.nodes');
    Route::get('/new', [Admin\NodesController::class, 'create'])->name('admin.nodes.new');
    Route::get('/view/{node:id}', [Admin\Nodes\NodeViewController::class, 'index'])->name('admin.nodes.view');
    Route::get('/view/{node:id}/settings', [Admin\Nodes\NodeViewController::class, 'settings'])->name('admin.nodes.view.settings');
    Route::get('/view/{node:id}/configuration', [Admin\Nodes\NodeViewController::class, 'configuration'])->name('admin.nodes.view.configuration');
    Route::get('/view/{node:id}/allocation', [Admin\Nodes\NodeViewController::class, 'allocations'])->name('admin.nodes.view.allocation');
    Route::get('/view/{node:id}/servers', [Admin\Nodes\NodeViewController::class, 'servers'])->name('admin.nodes.view.servers');
    Route::get('/view/{node:id}/system-information', Admin\Nodes\SystemInformationController::class)->name('admin.nodes.system-information')->middleware('throttle:workspace.read');

    Route::post('/new', [Admin\NodesController::class, 'store']);
    Route::post('/view/{node:id}/host-sample', [Admin\Nodes\SystemInformationController::class, 'sample'])
        ->name('admin.nodes.host-sample')->middleware('throttle:workspace.interactive');
    Route::post('/view/{node:id}/allocation', [Admin\NodesController::class, 'createAllocation']);
    Route::post('/view/{node:id}/allocation/remove', [Admin\NodesController::class, 'allocationRemoveBlock'])->name('admin.nodes.view.allocation.removeBlock');
    Route::post('/view/{node:id}/allocation/alias', [Admin\NodesController::class, 'allocationSetAlias'])->name('admin.nodes.view.allocation.setAlias');
    Route::post('/view/{node:id}/settings/token', Admin\NodeAutoDeployController::class)->name('admin.nodes.view.configuration.token');

    Route::patch('/view/{node:id}/settings', [Admin\NodesController::class, 'updateSettings']);

    Route::delete('/view/{node:id}/delete', [Admin\NodesController::class, 'delete'])->name('admin.nodes.view.delete');
    Route::delete('/view/{node:id}/allocation/remove/{allocation:id}', [Admin\NodesController::class, 'allocationRemoveSingle'])->name('admin.nodes.view.allocation.removeSingle');
    Route::delete('/view/{node:id}/allocations', [Admin\NodesController::class, 'allocationRemoveMultiple'])->name('admin.nodes.view.allocation.removeMultiple');
});

/*
|--------------------------------------------------------------------------
| Mount Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/mounts
|
*/
Route::group(['prefix' => 'mounts'], function () {
    Route::get('/', [Admin\MountController::class, 'index'])->name('admin.mounts');
    Route::get('/view/{mount:id}', [Admin\MountController::class, 'view'])->name('admin.mounts.view');

    Route::post('/', [Admin\MountController::class, 'create']);
    Route::post('/{mount:id}/eggs', [Admin\MountController::class, 'addEggs'])->name('admin.mounts.eggs');
    Route::post('/{mount:id}/nodes', [Admin\MountController::class, 'addNodes'])->name('admin.mounts.nodes');

    Route::patch('/view/{mount:id}', [Admin\MountController::class, 'update']);

    Route::delete('/{mount:id}/eggs/{egg_id}', [Admin\MountController::class, 'deleteEgg']);
    Route::delete('/{mount:id}/nodes/{node_id}', [Admin\MountController::class, 'deleteNode']);
});

/*
|--------------------------------------------------------------------------
| Nest Controller Routes
|--------------------------------------------------------------------------
|
| Endpoint: /admin/nests
|
*/
Route::group(['prefix' => 'nests'], function () {
    Route::get('/', [Admin\Nests\NestController::class, 'index'])->name('admin.nests');
    Route::get('/new', [Admin\Nests\NestController::class, 'create'])->name('admin.nests.new');
    Route::get('/view/{nest:id}', [Admin\Nests\NestController::class, 'view'])->name('admin.nests.view');
    Route::get('/egg/new', [Admin\Nests\EggController::class, 'create'])->name('admin.nests.egg.new');
    Route::get('/egg/{egg:id}', [Admin\Nests\EggController::class, 'view'])->name('admin.nests.egg.view');
    Route::get('/egg/{egg:id}/export', [Admin\Nests\EggShareController::class, 'export'])->name('admin.nests.egg.export');
    Route::get('/egg/{egg:id}/variables', [Admin\Nests\EggVariableController::class, 'view'])->name('admin.nests.egg.variables');
    Route::get('/egg/{egg:id}/scripts', [Admin\Nests\EggScriptController::class, 'index'])->name('admin.nests.egg.scripts');

    Route::post('/new', [Admin\Nests\NestController::class, 'store']);
    Route::post('/import', [Admin\Nests\EggShareController::class, 'import'])->name('admin.nests.egg.import');
    Route::post('/egg/new', [Admin\Nests\EggController::class, 'store']);
    Route::post('/egg/{egg:id}/variables', [Admin\Nests\EggVariableController::class, 'store']);

    Route::put('/egg/{egg:id}', [Admin\Nests\EggShareController::class, 'update']);

    Route::patch('/view/{nest:id}', [Admin\Nests\NestController::class, 'update']);
    Route::patch('/egg/{egg:id}', [Admin\Nests\EggController::class, 'update']);
    Route::patch('/egg/{egg:id}/scripts', [Admin\Nests\EggScriptController::class, 'update']);
    Route::patch('/egg/{egg:id}/variables/{variable:id}', [Admin\Nests\EggVariableController::class, 'update'])->name('admin.nests.egg.variables.edit');

    Route::delete('/view/{nest:id}', [Admin\Nests\NestController::class, 'destroy']);
    Route::delete('/egg/{egg:id}', [Admin\Nests\EggController::class, 'destroy']);
    Route::delete('/egg/{egg:id}/variables/{variable:id}', [Admin\Nests\EggVariableController::class, 'destroy']);
});
