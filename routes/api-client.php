<?php

use Pterodactyl\Enum\ResourceLimit;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Controllers\Api\Client;
use Pterodactyl\Http\Middleware\Activity\ServerSubject;
use Pterodactyl\Http\Middleware\Activity\AccountSubject;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use Pterodactyl\Http\Middleware\Api\Client\Server\ResourceBelongsToServer;
use Pterodactyl\Http\Middleware\Api\Client\Server\AuthenticateServerAccess;

/*
|--------------------------------------------------------------------------
| Client Control API
|--------------------------------------------------------------------------
|
| Endpoint: /api/client
|
*/
Route::get('/', [Client\ClientController::class, 'index'])->name('api:client.index');
Route::get('/permissions', [Client\ClientController::class, 'permissions']);
Route::get('/nodeaevor/notifications',[Client\NotificationCenterController::class,'index'])->middleware('throttle:workspace.read');
Route::post('/nodeaevor/notifications',[Client\NotificationCenterController::class,'change'])->middleware('throttle:30,1');
Route::put('/nodeaevor/notifications/preferences',[Client\NotificationCenterController::class,'preferences'])->middleware('throttle:10,1');

Route::get('/nodeaevor/staff/nodes/{id}', [Client\StaffInspectionController::class, 'node'])->whereNumber('id')->middleware('throttle:workspace.read');
Route::get('/nodeaevor/staff/servers/{id}', [Client\StaffInspectionController::class, 'server'])->whereNumber('id');

Route::prefix('/account')->middleware(AccountSubject::class)->group(function () {
    Route::prefix('/')->withoutMiddleware(RequireTwoFactorAuthentication::class)->group(function () {
        Route::get('/', [Client\AccountController::class, 'index'])->name('api:client.account');
        Route::get('/two-factor', [Client\TwoFactorController::class, 'index']);
        Route::post('/two-factor', [Client\TwoFactorController::class, 'store']);
        Route::post('/two-factor/disable', [Client\TwoFactorController::class, 'delete']);
    });

    Route::put('/email', [Client\AccountController::class, 'updateEmail'])
        ->middleware('throttle')
        ->name('api:client.account.update-email');
    Route::put('/password', [Client\AccountController::class, 'updatePassword'])->name('api:client.account.update-password');

    Route::get('/workspace-preferences', [Client\WorkspacePreferencesController::class, 'show'])->middleware('throttle:workspace.read');
    Route::put('/workspace-preferences', [Client\WorkspacePreferencesController::class, 'update'])->middleware('throttle:workspace.interactive');

    Route::get('/staff-credentials', [Client\StaffCredentialController::class, 'index']);
    Route::post('/staff-credentials', [Client\StaffCredentialController::class, 'create'])->middleware('throttle:6,1');
    Route::delete('/staff-credentials/{id}', [Client\StaffCredentialController::class, 'revoke'])->whereUuid('id')->middleware('throttle:6,1');

    Route::post('/trusted-devices', [Client\SessionController::class, 'enrollDevice'])->middleware('throttle:6,1');
    Route::delete('/trusted-devices/{id}', [Client\SessionController::class, 'revokeDevice'])->whereUuid('id')->middleware('throttle:6,1');
    Route::get('/identities', [Client\ExternalIdentityController::class, 'index']);
    Route::post('/identities/{provider}/start', [Client\ExternalIdentityController::class, 'start'])->whereIn('provider',['discord','google','oidc'])->middleware('throttle:6,1');
    Route::delete('/identities/{id}', [Client\ExternalIdentityController::class, 'revoke'])->whereUuid('id')->middleware('throttle:6,1');
    Route::get('/passkeys', [Client\PasskeyController::class, 'index']);
    Route::post('/passkeys/options', [Client\PasskeyController::class, 'options'])->middleware('throttle:6,1');
    Route::post('/passkeys', [Client\PasskeyController::class, 'store'])->middleware('throttle:6,1');
    Route::delete('/passkeys/{id}', [Client\PasskeyController::class, 'revoke'])->whereUuid('id')->middleware('throttle:6,1');
    Route::get('/sessions', [Client\SessionController::class, 'index']);
    Route::delete('/sessions/{id}', [Client\SessionController::class, 'revoke'])->whereUuid('id')->middleware('throttle:6,1');

    Route::get('/activity', Client\ActivityLogController::class)->name('api:client.account.activity');

    Route::get('/api-keys', [Client\ApiKeyController::class, 'index']);
    Route::post('/api-keys', [Client\ApiKeyController::class, 'store']);
    Route::delete('/api-keys/{identifier}', [Client\ApiKeyController::class, 'delete']);

    Route::prefix('/ssh-keys')->group(function () {
        Route::get('/', [Client\SSHKeyController::class, 'index']);
        Route::post('/', [Client\SSHKeyController::class, 'store']);
        Route::post('/remove', [Client\SSHKeyController::class, 'delete']);
    });
});

/*
|--------------------------------------------------------------------------
| Client Control API
|--------------------------------------------------------------------------
|
| Endpoint: /api/client/servers/{server}
|
*/
Route::group([
    'prefix' => '/servers/{server}',
    'middleware' => [
        ServerSubject::class,
        AuthenticateServerAccess::class,
        ResourceBelongsToServer::class,
    ],
], function () {
    Route::get('/', [Client\Servers\ServerController::class, 'index'])->name('api:client:server.view');
    Route::middleware([ResourceLimit::Websocket->middleware()])
        ->get('/websocket', Client\Servers\WebsocketController::class)
        ->name('api:client:server.ws');
    Route::get('/resources', Client\Servers\ResourceUtilizationController::class)->name('api:client:server.resources');
    Route::get('/activity', Client\Servers\ActivityLogController::class)->name('api:client:server.activity');

    Route::get('/console-snapshots', [Client\Servers\ConsoleSnapshotController::class, 'index'])->middleware('throttle:workspace.read');
    Route::post('/console-snapshots', [Client\Servers\ConsoleSnapshotController::class, 'create'])->middleware('throttle:3,1');
    Route::get('/console-snapshots/{snapshot}', [Client\Servers\ConsoleSnapshotController::class, 'show'])->whereUuid('snapshot')->middleware('throttle:workspace.read');
    Route::delete('/console-snapshots/{snapshot}', [Client\Servers\ConsoleSnapshotController::class, 'destroy'])->whereUuid('snapshot')->middleware('throttle:6,1');

    Route::post('/command', [Client\Servers\CommandController::class, 'index']);
    Route::post('/power', [Client\Servers\PowerController::class, 'index']);

    Route::group(['prefix' => '/databases'], function () {
        Route::get('/', [Client\Servers\DatabaseController::class, 'index']);
        Route::middleware([ResourceLimit::Database->middleware()])
            ->post('/', [Client\Servers\DatabaseController::class, 'store']);
        Route::post('/{database}/rotate-password', [Client\Servers\DatabaseController::class, 'rotatePassword']);
        Route::post('/{database}/snapshot/export', [Client\Servers\DatabaseTransferController::class,'export'])->middleware('throttle:2,1');
        Route::post('/{database}/snapshot/restore', [Client\Servers\DatabaseTransferController::class,'restore'])->middleware('throttle:2,1');
        Route::post('/{database}/snapshot/copy', [Client\Servers\DatabaseTransferController::class,'copy'])->middleware('throttle:2,1');
        Route::get('/{database}/administration', [Client\Servers\DatabaseController::class, 'administration'])->middleware('throttle:10,1');
        Route::post('/{database}/health', [Client\Servers\DatabaseController::class, 'health'])->middleware('throttle:6,1');
        Route::post('/{database}/reveal-password', [Client\Servers\DatabaseController::class, 'reveal'])->middleware('throttle:10,1');
        Route::delete('/{database}', [Client\Servers\DatabaseController::class, 'delete']);
    });

    Route::group(['prefix' => '/files'], function () {
        Route::get('/list', [Client\Servers\FileController::class, 'directory']);
        Route::get('/contents', [Client\Servers\FileController::class, 'contents']);
        Route::get('/preview', Client\Servers\FilePreviewController::class)->middleware('throttle:workspace.read');
        Route::get('/editor-snapshot', [Client\Servers\GuardedFileController::class, 'snapshot'])->middleware('throttle:workspace.read');
        Route::post('/editor-search', [Client\Servers\GuardedFileController::class, 'search'])->middleware('throttle:workspace.interactive');
        Route::get('/editor-history', [Client\Servers\GuardedFileController::class, 'history'])->middleware('throttle:workspace.read');
        Route::get('/editor-history/{version}', [Client\Servers\GuardedFileController::class, 'version'])->whereUuid('version')->middleware('throttle:workspace.read');
        Route::post('/editor-write', [Client\Servers\GuardedFileController::class, 'write'])->middleware('throttle:workspace.interactive');
        Route::get('/download', [Client\Servers\FileController::class, 'download']);
        Route::put('/rename', [Client\Servers\FileController::class, 'rename']);
        Route::post('/copy', [Client\Servers\FileController::class, 'copy']);
        Route::post('/write', [Client\Servers\FileController::class, 'write']);
        Route::post('/compress', [Client\Servers\FileController::class, 'compress']);
        Route::post('/decompress', [Client\Servers\FileController::class, 'decompress']);
        Route::post('/delete', [Client\Servers\FileController::class, 'delete']);
        Route::post('/create-folder', [Client\Servers\FileController::class, 'create']);
        Route::post('/chmod', [Client\Servers\FileController::class, 'chmod']);
        Route::middleware([ResourceLimit::FilePull->middleware()])
            ->post('/pull', [Client\Servers\FileController::class, 'pull']);
        Route::get('/upload', Client\Servers\FileUploadController::class);
    });

    Route::post('/workflows/preview', Client\Servers\WorkflowPreviewController::class)->middleware('throttle:workspace.interactive');
    Route::post('/workflows/triggers', [Client\Servers\WorkflowTriggerController::class,'store'])->middleware('throttle:5,1');
    Route::get('/workflows/triggers', [Client\Servers\WorkflowTriggerController::class,'index'])->middleware('throttle:20,1');
    Route::delete('/workflows/triggers/{trigger}', [Client\Servers\WorkflowTriggerController::class,'disable'])->where('trigger','[a-f0-9]{32}');
    Route::post('/workflows/triggers/{trigger}/event', [Client\Servers\WorkflowTriggerController::class,'event'])->where('trigger','[a-f0-9]{32}')->middleware('throttle:10,1');
    Route::post('/workflows/runs', [Client\Servers\WorkflowRunController::class,'start'])->middleware('throttle:5,1');
    Route::get('/workflows/events', [Client\Servers\WorkflowRunController::class,'events'])->middleware('throttle:20,1');
    Route::post('/workflows/events/{event}/acknowledge', [Client\Servers\WorkflowRunController::class,'acknowledge'])->whereNumber('event')->middleware('throttle:20,1');
    Route::get('/workflows/runs', [Client\Servers\WorkflowRunController::class,'index'])->middleware('throttle:20,1');
    Route::get('/workflows/runs/{run}', [Client\Servers\WorkflowRunController::class,'show'])->where('run','[a-f0-9]{32}')->middleware('throttle:30,1');
    Route::post('/workflows/runs/{run}/cancel', [Client\Servers\WorkflowRunController::class,'cancel'])->where('run','[a-f0-9]{32}')->middleware('throttle:10,1');

    Route::group(['prefix' => '/schedules'], function () {
        Route::get('/', [Client\Servers\ScheduleController::class, 'index']);
        Route::middleware([ResourceLimit::Schedule->middleware()])
            ->post('/', [Client\Servers\ScheduleController::class, 'store']);
        Route::get('/{schedule}', [Client\Servers\ScheduleController::class, 'view']);
        Route::post('/{schedule}', [Client\Servers\ScheduleController::class, 'update']);
        Route::get('/{schedule}/history', [Client\Servers\ScheduleController::class, 'history']);
        Route::post('/{schedule}/execute', [Client\Servers\ScheduleController::class, 'execute']);
        Route::delete('/{schedule}', [Client\Servers\ScheduleController::class, 'delete']);

        Route::post('/{schedule}/tasks', [Client\Servers\ScheduleTaskController::class, 'store']);
        Route::post('/{schedule}/tasks/{task}', [Client\Servers\ScheduleTaskController::class, 'update']);
        Route::delete('/{schedule}/tasks/{task}', [Client\Servers\ScheduleTaskController::class, 'delete']);
    });

    Route::group(['prefix' => '/network'], function () {
        Route::get('/allocations', [Client\Servers\NetworkAllocationController::class, 'index']);
        Route::middleware([ResourceLimit::Allocation->middleware()])
            ->post('/allocations', [Client\Servers\NetworkAllocationController::class, 'store']);
        Route::post('/allocations/{allocation}', [Client\Servers\NetworkAllocationController::class, 'update']);
        Route::post('/allocations/{allocation}/primary', [Client\Servers\NetworkAllocationController::class, 'setPrimary']);
        Route::delete('/allocations/{allocation}', [Client\Servers\NetworkAllocationController::class, 'delete']);
    });

    Route::group(['prefix' => '/users'], function () {
        Route::get('/', [Client\Servers\SubuserController::class, 'index']);
        Route::middleware([ResourceLimit::Subuser->middleware()])
            ->post('/', [Client\Servers\SubuserController::class, 'store']);
        Route::get('/{user}', [Client\Servers\SubuserController::class, 'view']);
        Route::get('/{user}/resource-scope', [Client\Servers\ResourceScopeController::class,'show']);
        Route::put('/{user}/resource-scope', [Client\Servers\ResourceScopeController::class,'update'])->middleware('throttle:10,1');
        Route::post('/{user}', [Client\Servers\SubuserController::class, 'update']);
        Route::delete('/{user}', [Client\Servers\SubuserController::class, 'delete']);
    });

    Route::group(['prefix' => '/backups'], function () {
        Route::get('/', [Client\Servers\BackupController::class, 'index']);
        Route::get('/events', [Client\Servers\BackupController::class, 'events'])->middleware('throttle:20,1');
        Route::post('/', [Client\Servers\BackupController::class, 'store']);
        Route::get('/{backup}', [Client\Servers\BackupController::class, 'view']);
        Route::get('/{backup}/download', [Client\Servers\BackupController::class, 'download']);
        Route::post('/{backup}/lock', [Client\Servers\BackupController::class, 'toggleLock']);
        Route::middleware([ResourceLimit::Backup->middleware()])
            ->post('/{backup}/restore', [Client\Servers\BackupController::class, 'restore']);
        Route::delete('/{backup}', [Client\Servers\BackupController::class, 'delete']);
    });

    Route::get('/game-toolkit', [Client\Servers\GameToolkitController::class,'show'])->middleware('throttle:10,1');
    Route::get('/game-toolkit/resources', [Client\Servers\GameToolkitController::class,'resources'])->middleware('throttle:10,1');

    Route::prefix('/minecraft')->middleware('throttle:10,1')->group(function () {
        Route::get('/capability',[Client\Servers\MinecraftPlanController::class,'capability']);
        Route::get('/properties',Client\Servers\MinecraftPropertiesController::class);
        Route::get('/players/status',Client\Servers\MinecraftStatusController::class)->middleware('throttle:6,1');
        Route::post('/players/command',Client\Servers\MinecraftPlayerController::class)->middleware('throttle:3,1');
        Route::get('/games',[Client\Servers\MinecraftPlanController::class,'games']);
        Route::get('/builds',[Client\Servers\MinecraftPlanController::class,'builds']);
        Route::get('/content/versions',[Client\Servers\MinecraftPlanController::class,'versions']);
        Route::post('/plans',[Client\Servers\MinecraftPlanController::class,'store'])->middleware('throttle:3,1');
        Route::get('/plans/{plan}',[Client\Servers\MinecraftPlanController::class,'show'])->where('plan','[a-f0-9]{32}');
        Route::get('/plans/{plan}/receipts',[Client\Servers\MinecraftPlanController::class,'receipts'])->where('plan','[a-f0-9]{32}');
        Route::post('/plans/{plan}/approve',[Client\Servers\MinecraftPlanController::class,'approve'])->where('plan','[a-f0-9]{32}')->middleware('throttle:3,1');
    });

    Route::group(['prefix' => '/startup'], function () {
        Route::get('/', [Client\Servers\StartupController::class, 'index']);
        Route::put('/variable', [Client\Servers\StartupController::class, 'update']);
    });

    Route::group(['prefix' => '/settings'], function () {
        Route::post('/rename', [Client\Servers\SettingsController::class, 'rename']);
        Route::post('/reinstall', [Client\Servers\SettingsController::class, 'reinstall']);
        Route::put('/docker-image', [Client\Servers\SettingsController::class, 'dockerImage']);
    });
});
