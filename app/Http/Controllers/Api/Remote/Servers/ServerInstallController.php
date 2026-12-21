<?php

namespace Pterodactyl\Http\Controllers\Api\Remote\Servers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Exceptions\Http\HttpForbiddenException;
use Pterodactyl\Repositories\Eloquent\ServerRepository;
use Pterodactyl\Events\Server\Installed as ServerInstalled;
use Illuminate\Contracts\Events\Dispatcher as EventDispatcher;
use Pterodactyl\Http\Requests\Api\Remote\InstallationDataRequest;

class ServerInstallController extends Controller
{
    /**
     * ServerInstallController constructor.
     */
    public function __construct(private ServerRepository $repository, private EventDispatcher $eventDispatcher)
    {
    }

    /**
     * Returns installation information for a server.
     *
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function index(Request $request, string $uuid): JsonResponse
    {
        $server = $this->repository->getByUuid($uuid);
        $egg = $server->egg;

        if (! $server->node->is($request->attributes->get('node'))) {
            throw new HttpForbiddenException('Requesting node does not have permission to access this server.');
        }

        if (!\Pterodactyl\Services\NodeAevor\Stage09\EggApproval::enabled() && !\Pterodactyl\Services\NodeAevor\Stage09\InstallAttempts::enabled()) {
            return new JsonResponse(['container_image'=>$egg->copy_script_container, 'entrypoint'=>$egg->copy_script_entry, 'script'=>$egg->copy_script_install]);
        }

        // Serialize the same effective script values that are hashed for review. Never
        // re-read inherited script fields after the digest check.
        $snapshot=\Pterodactyl\Services\NodeAevor\Stage09\ReviewedTemplate::snapshot($egg);
        $digest=\Pterodactyl\Services\NodeAevor\Stage09\TemplateManifest::digest($snapshot);
        $approval=\Pterodactyl\Services\NodeAevor\Stage09\EggApproval::class;
        if ($approval::enabled()) {
            abort_unless($approval::matches($approval::latest($egg),$digest) && in_array($server->image,array_values($snapshot['images']??[]),true),409,'Reviewed installation configuration changed.');
        }
        if (\Pterodactyl\Services\NodeAevor\Stage09\InstallAttempts::enabled()) {
            $attemptId=$request->query('attempt');
            abort_unless(is_string($attemptId)&&preg_match('/\A[a-f0-9]{32}\z/',$attemptId),409,'Correlated installation attempt required.');
            $attempt=\Illuminate\Support\Facades\DB::table('nodeaevor_install_attempts')->where('server_id',$server->id)->where('state','reserved')->where('attempt',$attemptId)->first();
            abort_unless($attempt && (int)$attempt->node_id===$server->node_id && $server->status===Server::STATUS_INSTALLING && is_string($attempt->egg_digest) && hash_equals($attempt->egg_digest,$digest),409,'Installation reservation or reviewed configuration changed.');
        }
        return new JsonResponse([
            'container_image' => $snapshot['script_container'],
            'entrypoint' => $snapshot['script_entry'],
            'script' => $snapshot['script'],
        ]);
    }

    /**
     * Updates the installation state of a server.
     *
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     * @throws \Pterodactyl\Exceptions\Model\DataValidationException
     */
    public function store(InstallationDataRequest $request, string $uuid): JsonResponse
    {
        $server = $this->repository->getByUuid($uuid);
        $status = null;

        if (! $server->node->is($request->attributes->get('node'))) {
            throw new HttpForbiddenException('Requesting node does not have permission to access this server.');
        }

        $callback = \Illuminate\Support\Facades\DB::transaction(function () use ($server, $request) {
            $locked = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            if (!$locked->node->is($request->attributes->get('node'))) throw new HttpForbiddenException('Server node changed.');
            $before = $locked->status;
            if (!\Pterodactyl\Services\NodeAevor\Stage09\InstallAttempts::consume($locked,$request->input('attempt'),$request->boolean('reinstall'),$request->boolean('successful'))) {
                return ['initial'=>false,'notify'=>false]; // Stale or uncorrelated callback cannot mutate state.
            }
            $status = \Pterodactyl\Services\NodeAevor\Stage09\LifecyclePolicy::callbackStatus($before, $request->boolean('successful'), $request->boolean('reinstall'));
            // Stock callbacks have no attempt ID: log observations, not proof of a particular run.
            if ($before !== Server::STATUS_RESTORING_BACKUP) {
                $this->repository->update($locked->id, ['status' => $status, 'installed_at' => CarbonImmutable::now()], true, true);
            }
            \Pterodactyl\Services\NodeAevor\Stage09\LifecycleHistory::record($locked, $request->boolean('successful') ? 'callback_success' : 'callback_failure', $before, $status);
            return ['initial'=>is_null($locked->installed_at), 'notify'=>$request->boolean('successful') && $before === Server::STATUS_INSTALLING];
        });

        // If the server successfully installed, fire installed event.
        // This logic allows individually disabling install and reinstall notifications separately.
        $isInitialInstall = $callback['initial'];
        if ($callback['notify'] && $isInitialInstall && config()->get('pterodactyl.email.send_install_notification', true)) {
            $this->eventDispatcher->dispatch(new ServerInstalled($server));
        } elseif ($callback['notify'] && !$isInitialInstall && config()->get('pterodactyl.email.send_reinstall_notification', true)) {
            $this->eventDispatcher->dispatch(new ServerInstalled($server));
        }

        return new JsonResponse([], Response::HTTP_NO_CONTENT);
    }
}
