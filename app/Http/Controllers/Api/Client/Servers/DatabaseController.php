<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\Encryption\Encrypter;
use Pterodactyl\Http\Requests\Api\Client\Servers\Databases\RevealDatabasePasswordRequest;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Database;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Services\Databases\DatabasePasswordService;
use Pterodactyl\Transformers\Api\Client\DatabaseTransformer;
use Pterodactyl\Services\Databases\DatabaseManagementService;
use Pterodactyl\Services\Databases\DeployServerDatabaseService;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Http\Requests\Api\Client\Servers\Databases\GetDatabasesRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Databases\StoreDatabaseRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Databases\DeleteDatabaseRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Databases\RotatePasswordRequest;

class DatabaseController extends ClientApiController
{
    /**
     * DatabaseController constructor.
     */
    public function __construct(
        private DeployServerDatabaseService $deployDatabaseService,
        private DatabaseManagementService $managementService,
        private DatabasePasswordService $passwordService,
    ) {
        parent::__construct();
    }

    /**
     * Return all the databases that belong to the given server.
     */
    public function index(GetDatabasesRequest $request, Server $server): array
    {
        return $this->fractal->collection(\Pterodactyl\Services\NodeAevor\Stage08\ResourceScope::query($request->user(), $server, 'database')->get())
            ->transformWith($this->getTransformer(DatabaseTransformer::class))
            ->toArray();
    }

    /**
     * Create a new database for the given server and return it.
     *
     * @throws \Throwable
     * @throws \Pterodactyl\Exceptions\Service\Database\TooManyDatabasesException
     * @throws \Pterodactyl\Exceptions\Service\Database\DatabaseClientFeatureNotEnabledException
     */
    public function store(StoreDatabaseRequest $request, Server $server): array
    {
        $database = Activity::event('server:database.create')->transaction(function ($log) use ($request, $server) {
            // Serialize admissions even when there are no database rows yet.
            $server = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            if ($server->database_limit !== null && $server->databases()->count() >= $server->database_limit) {
                throw new DisplayException('Cannot create additional databases on this server: limit has been reached.');
            }

            $database = $this->deployDatabaseService->handle($server, $request->validated());

            $log->subject($database)->property('name', $database->database);

            return $database;
        });

        return $this->fractal->item($database)
            ->parseIncludes(['password'])
            ->transformWith($this->getTransformer(DatabaseTransformer::class))
            ->toArray();
    }

    /**
     * Rotates the password for the given server model and returns a fresh instance to
     * the caller.
     *
     * @throws \Throwable
     */
    public function rotatePassword(RotatePasswordRequest $request, Server $server, Database $database): array
    {
        Activity::event('server:database.rotate-password')
            ->subject($database)
            ->property('name', $database->database)
            ->transaction(fn () => $this->passwordService->handle($database));

        return $this->fractal->item($database->refresh())
            ->parseIncludes(['password'])
            ->transformWith($this->getTransformer(DatabaseTransformer::class))
            ->toArray();
    }

    public function health(GetDatabasesRequest $request, Server $server, Database $database, \Pterodactyl\Services\NodeAevor\Stage08\DatabaseHealth $health): JsonResponse
    {
        abort_unless(config('nodeaevor.stage08.database_health', false), 404);
        $database = $server->databases()->whereKey($database->id)->firstOrFail();
        return new JsonResponse($health->inspect($database), 200, ['Cache-Control' => 'private, no-store']);
    }

    public function administration(GetDatabasesRequest $request, Server $server, Database $database): JsonResponse
    {
        abort_unless($request->user()->can('database.view_password',$server),403);
        $database=$server->databases()->whereKey($database->id)->firstOrFail();
        $link=config('nodeaevor.stage08.database_admin_links',[])[$database->database_host_id]??null;
        $url=\Pterodactyl\Services\NodeAevor\Stage08\DatabaseAdminLink::validate($link);
        return new JsonResponse(['url'=>$url],200,['Cache-Control'=>'private,no-store']);
    }

    /** Explicit reveal for the customer UI; legacy authorized includes remain compatible. */
    public function reveal(RevealDatabasePasswordRequest $request, Server $server, Database $database, Encrypter $encrypter): JsonResponse
    {
        // ResourceBelongsToServer already checks scope. Repeat against current state before reading a secret.
        $database = $server->databases()->whereKey($database->id)->firstOrFail();
        Activity::event('server:database.password-reveal')->subject($database)->log();
        return new JsonResponse(['password' => $encrypter->decrypt($database->password)], 200, [
            'Cache-Control' => 'private, no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    /**
     * Removes a database from the server.
     *
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function delete(DeleteDatabaseRequest $request, Server $server, Database $database): Response
    {
        $this->managementService->delete($database);

        Activity::event('server:database.delete')
            ->subject($database)
            ->property('name', $database->database)
            ->log();

        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
