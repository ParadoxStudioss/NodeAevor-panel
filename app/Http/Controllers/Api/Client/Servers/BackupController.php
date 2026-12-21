<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\Request;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Permission;
use Illuminate\Auth\Access\AuthorizationException;
use Pterodactyl\Services\Backups\DeleteBackupService;
use Pterodactyl\Services\Backups\DownloadLinkService;
use Pterodactyl\Repositories\Eloquent\BackupRepository;
use Pterodactyl\Services\Backups\InitiateBackupService;
use Pterodactyl\Repositories\Wings\DaemonBackupRepository;
use Pterodactyl\Transformers\Api\Client\BackupTransformer;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Pterodactyl\Http\Requests\Api\Client\Servers\Backups\StoreBackupRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Backups\RestoreBackupRequest;

class BackupController extends ClientApiController
{
    /**
     * BackupController constructor.
     */
    public function __construct(
        private DaemonBackupRepository $daemonRepository,
        private DeleteBackupService $deleteBackupService,
        private InitiateBackupService $initiateBackupService,
        private DownloadLinkService $downloadLinkService,
        private BackupRepository $repository,
    ) {
        parent::__construct();
    }

    /**
     * Returns all the backups for a given server instance in a paginated
     * result set.
     *
     * @throws AuthorizationException
     */
    public function index(Request $request, Server $server): array
    {
        if (!$request->user()->can(Permission::ACTION_BACKUP_READ, $server)) {
            throw new AuthorizationException();
        }

        $limit = min($request->query('per_page') ?? 20, 50);

        return $this->fractal->collection(\Pterodactyl\Services\NodeAevor\Stage08\ResourceScope::query($request->user(), $server, 'backup')->paginate($limit))
            ->transformWith($this->getTransformer(BackupTransformer::class))
            ->addMeta([
                'backup_count' => $this->repository->getNonFailedBackups($server)->count(),
            ])
            ->toArray();
    }

    public function events(Request $request,Server $server): JsonResponse
    {
        abort_unless(config('nodeaevor.stage08.resource_events',false),404);
        abort_unless($request->user()->can('backup.read',$server)&&$request->user()->can('activity.read',$server),403);
        $allowed=\Pterodactyl\Services\NodeAevor\Stage08\ResourceScope::query($request->user(),$server,'backup')->select('uuid');
        $events=\Illuminate\Support\Facades\DB::table(\Pterodactyl\Services\NodeAevor\Stage08\ResourceEvents::TABLE)->where('server_id',$server->id)->whereIn('resource',$allowed)->orderByDesc('id')->limit(100)->get(['id','kind','resource','created_at']);
        return new JsonResponse(['data'=>$events],200,['Cache-Control'=>'private,no-store']);
    }

    /**
     * Starts the backup process for a server.
     *
     * @throws \Spatie\Fractalistic\Exceptions\InvalidTransformation
     * @throws \Spatie\Fractalistic\Exceptions\NoTransformerSpecified
     * @throws \Throwable
     */
    public function store(StoreBackupRequest $request, Server $server): array
    {
        $action = $this->initiateBackupService
            ->setIgnoredFiles(explode(PHP_EOL, $request->input('ignored') ?? ''));

        // Only set the lock status if the user even has permission to delete backups,
        // otherwise ignore this status. This gets a little funky since it isn't clear
        // how best to allow a user to create a backup that is locked without also preventing
        // them from just filling up a server with backups that can never be deleted?
        if ($request->user()->can(Permission::ACTION_BACKUP_DELETE, $server)) {
            $action->setIsLocked($request->boolean('is_locked'));
        }

        $backup = Activity::event('server:backup.start')->transaction(function ($log) use ($action, $server, $request) {
            $backup = $action->handle($server, $request->input('name'));

            $log->subject($backup)->property([
                'name' => $backup->name,
                'locked' => $backup->is_locked,
            ]);

            return $backup;
        });

        return $this->fractal->item($backup)
            ->transformWith($this->getTransformer(BackupTransformer::class))
            ->toArray();
    }

    /**
     * Toggles the lock status of a given backup for a server.
     *
     * @throws \Throwable
     * @throws AuthorizationException
     */
    public function toggleLock(Request $request, Server $server, Backup $backup): array
    {
        if (!$request->user()->can(Permission::ACTION_BACKUP_DELETE, $server)) {
            throw new AuthorizationException();
        }

        $backup = \Illuminate\Support\Facades\DB::transaction(function () use ($server, $backup) {
            $current = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            $current->validateCurrentState();
            $model = $current->backups()->whereKey($backup->id)->lockForUpdate()->firstOrFail();
            $action = $model->is_locked ? 'server:backup.unlock' : 'server:backup.lock';
            $model->update(['is_locked' => !$model->is_locked]);
            Activity::event($action)->subject($model)->property('name', $model->name)->log();
            return $model;
        });

        return $this->fractal->item($backup)
            ->transformWith($this->getTransformer(BackupTransformer::class))
            ->toArray();
    }

    /**
     * Returns information about a single backup.
     *
     * @throws AuthorizationException
     */
    public function view(Request $request, Server $server, Backup $backup): array
    {
        if (!$request->user()->can(Permission::ACTION_BACKUP_READ, $server)) {
            throw new AuthorizationException();
        }

        return $this->fractal->item($backup)
            ->transformWith($this->getTransformer(BackupTransformer::class))
            ->toArray();
    }

    /**
     * Deletes a backup from the panel as well as the remote source where it is currently
     * being stored.
     *
     * @throws \Throwable
     */
    public function delete(Request $request, Server $server, Backup $backup): JsonResponse
    {
        if (!$request->user()->can(Permission::ACTION_BACKUP_DELETE, $server)) {
            throw new AuthorizationException();
        }

        $this->deleteBackupService->handle($backup);

        Activity::event('server:backup.delete')
            ->subject($backup)
            ->property(['name' => $backup->name, 'failed' => !$backup->is_successful])
            ->log();

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }

    /**
     * Download the backup for a given server instance. For daemon local files, the file
     * will be streamed back through the Panel. For AWS S3 files, a signed URL will be generated
     * which the user is redirected to.
     *
     * @throws \Throwable
     * @throws AuthorizationException
     */
    public function download(Request $request, Server $server, Backup $backup): JsonResponse
    {
        if (!$request->user()->can(Permission::ACTION_BACKUP_DOWNLOAD, $server)) {
            throw new AuthorizationException();
        }

        if ($backup->disk !== Backup::ADAPTER_AWS_S3 && $backup->disk !== Backup::ADAPTER_WINGS) {
            throw new BadRequestHttpException('The backup requested references an unknown disk driver type and cannot be downloaded.');
        }

        $url = $this->downloadLinkService->handle($backup, $request->user());

        Activity::event('server:backup.download')->subject($backup)->property('name', $backup->name)->log();

        return new JsonResponse([
            'object' => 'signed_url',
            'attributes' => ['url' => $url],
        ]);
    }

    /**
     * Handles restoring a backup by making a request to the Wings instance telling it
     * to begin the process of finding (or downloading) the backup and unpacking it
     * over the server files.
     *
     * If the "truncate" flag is passed through in this request then all the
     * files that currently exist on the server will be deleted before restoring.
     * Otherwise, the archive will simply be unpacked over the existing files.
     *
     * @throws \Throwable
     */
    public function restore(RestoreBackupRequest $request, Server $server, Backup $backup): JsonResponse
    {
        // Reserve under the same server lock as backup creation/deletion. Commit before dispatch,
        // so an ambiguous response cannot roll the reservation back after Wings has started.
        [$server, $backup, $url, $attempt] = \Illuminate\Support\Facades\DB::transaction(function () use ($server, $backup, $request) {
            $current = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            $model = $current->backups()->whereKey($backup->id)->lockForUpdate()->firstOrFail();
            if ($current->status !== null) {
                throw new BadRequestHttpException('This server is not currently in a state that allows for a backup to be restored.');
            }
            $current->validateCurrentState();
            if (!$model->is_successful || $model->completed_at === null) {
                throw new BadRequestHttpException('This backup cannot be restored at this time: not completed or failed.');
            }
            if ($current->backups()->whereNull('completed_at')->exists()) {
                throw new BadRequestHttpException('Wait for active backups before restoring.');
            }
            $url = $model->disk === Backup::ADAPTER_AWS_S3 ? $this->downloadLinkService->handle($model, $request->user()) : null;
            $attempt = null;
            if (config('nodeaevor.stage08.correlated_restore')) {
                $attempt = (string) \Illuminate\Support\Str::uuid();
                \Illuminate\Support\Facades\DB::table('nodeaevor_restore_attempts')->updateOrInsert(['server_id' => $current->id], [
                    'backup_id' => $model->id, 'attempt' => $attempt, 'state' => 'pending', 'started_at' => time(), 'finished_at' => null,
                ]);
            }
            $current->update(['status' => Server::STATUS_RESTORING_BACKUP]);
            Activity::event('server:backup.restore-started')->subject($model)
                ->property(['name' => $model->name, 'truncate' => $request->boolean('truncate')])->log();
            return [$current, $model, $url, $attempt];
        });
        try {
            $repository = $this->daemonRepository->setServer($server);
            if ($attempt === null) {
                $repository->restore($backup, $url, $request->boolean('truncate'));
            } else {
                $repository->restore($backup, $url, $request->boolean('truncate'), $attempt);
            }
        } catch (\Throwable $exception) {
            // Do not leak signed URLs or retry a possibly accepted destructive operation.
            if ($attempt !== null) {
                \Illuminate\Support\Facades\DB::table('nodeaevor_restore_attempts')->where('server_id', $server->id)
                    ->where('attempt', $attempt)->where('state', 'pending')->update(['state' => 'uncertain']);
            }
            Activity::event('server:backup.restore-uncertain')->subject($backup)->property('name', $backup->name)->log();
            throw new \Pterodactyl\Exceptions\DisplayException('Restore acceptance could not be confirmed. Do not retry until an operator reconciles the server state.');
        }

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }
}
