<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Illuminate\Http\Response;
use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Repositories\Eloquent\ServerRepository;
use Pterodactyl\Services\Servers\ReinstallServerService;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Pterodactyl\Http\Requests\Api\Client\Servers\Settings\RenameServerRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Settings\SetDockerImageRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Settings\ReinstallServerRequest;

class SettingsController extends ClientApiController
{
    /**
     * SettingsController constructor.
     */
    public function __construct(
        private ServerRepository $repository,
        private ReinstallServerService $reinstallServerService,
    ) {
        parent::__construct();
    }

    /**
     * Renames a server.
     *
     * @throws \Pterodactyl\Exceptions\Model\DataValidationException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function rename(RenameServerRequest $request, Server $server): JsonResponse
    {
        $name = $request->input('name');
        $description = $request->has('description') ? (string) $request->input('description') : $server->description;
        $this->repository->update($server->id, [
            'name' => $name,
            'description' => $description,
        ]);

        if ($server->name !== $name) {
            Activity::event('server:settings.rename')
                ->property(['old' => $server->name, 'new' => $name])
                ->log();
        }

        if ($server->description !== $description) {
            Activity::event('server:settings.description')
                ->property(['old' => $server->description, 'new' => $description])
                ->log();
        }

        return new JsonResponse([], Response::HTTP_NO_CONTENT);
    }

    /**
     * Reinstalls the server on the daemon.
     *
     * @throws \Throwable
     */
    public function reinstall(ReinstallServerRequest $request, Server $server): JsonResponse
    {
        if (config('nodeaevor.stage08.reinstall_backup_required', false) && config('nodeaevor.stage08.auto_preflight_backup', false)) {
            app(\Pterodactyl\Services\NodeAevor\Stage08\AutomaticBackupPreflight::class)->prepare($server,$request->user(),'Reinstall','settings.reinstall');
        }
        $this->reinstallServerService->handle($server);

        Activity::event('server:reinstall')->log();

        return new JsonResponse([], Response::HTTP_ACCEPTED);
    }

    /**
     * Changes the Docker image in use by the server.
     *
     * @throws \Throwable
     */
    public function dockerImage(SetDockerImageRequest $request, Server $server): JsonResponse
    {
        if ($server->image !== $request->input('docker_image') && config('nodeaevor.stage08.image_change_backup_required', false) && config('nodeaevor.stage08.auto_preflight_backup', false)) {
            if (!in_array($server->image, array_values($server->egg->docker_images), true) || !in_array($request->input('docker_image'), array_values($server->egg->docker_images), true)) {
                throw new BadRequestHttpException('This Docker image change is not available for the server.');
            }
            app(\Pterodactyl\Services\NodeAevor\Stage08\AutomaticBackupPreflight::class)->prepare($server,$request->user(),'Docker image change','startup.docker-image');
        }
        [$server, $original] = \Illuminate\Support\Facades\DB::transaction(function () use ($server, $request) {
            $current = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            \Pterodactyl\Services\NodeAevor\Stage17\LiveCutovers::assertConfigurationUnlocked($current);
            abort_unless($request->user()->can('startup.docker-image', $current), 403);
            if (!in_array($current->image, array_values($current->egg->docker_images), true)) {
                throw new BadRequestHttpException('This server\'s Docker image has been manually set by an administrator and cannot be updated.');
            }
            $original = $current->image;
            $requested = $request->input('docker_image');
            // Revalidate the allowlist under the locked server row as well.
            if (!in_array($requested, array_values($current->egg->docker_images), true)) {
                throw new BadRequestHttpException('This Docker image is not available for the server.');
            }
            if ($original !== $requested && config('nodeaevor.stage08.image_change_backup_required', false)) {
                app(\Pterodactyl\Services\NodeAevor\Stage08\ReinstallBackupGuard::class)->assertFresh($current, 'Docker image change');
            }
            $current->forceFill(['image' => $requested])->saveOrFail();
            return [$current, $original];
        });

        if ($original !== $server->image) {
            Activity::event('server:startup.image')
                ->property(['old' => $original, 'new' => $request->input('docker_image')])
                ->log();
        }

        return new JsonResponse([], Response::HTTP_NO_CONTENT);
    }
}
