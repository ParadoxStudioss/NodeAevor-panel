<?php

namespace Pterodactyl\Services\Servers;

use Ramsey\Uuid\Uuid;
use Pterodactyl\Services\NodeAevor\Stage09\ProvisioningPolicy;
use Pterodactyl\Exceptions\DisplayException;
use Illuminate\Support\Arr;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\User;
use Webmozart\Assert\Assert;
use Pterodactyl\Models\Server;
use Illuminate\Support\Collection;
use Pterodactyl\Models\Allocation;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Models\Objects\DeploymentObject;
use Pterodactyl\Repositories\Eloquent\ServerRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Services\Deployment\FindViableNodesService;
use Pterodactyl\Repositories\Eloquent\ServerVariableRepository;
use Pterodactyl\Services\Deployment\AllocationSelectionService;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

class ServerCreationService
{
    /**
     * ServerCreationService constructor.
     */
    public function __construct(
        private AllocationSelectionService $allocationSelectionService,
        private ConnectionInterface $connection,
        private DaemonServerRepository $daemonServerRepository,
        private FindViableNodesService $findViableNodesService,
        private ServerRepository $repository,
        private ServerDeletionService $serverDeletionService,
        private ServerVariableRepository $serverVariableRepository,
        private VariableValidatorService $validatorService,
    ) {
    }

    /**
     * Create a server on the Panel and trigger a request to the Daemon to begin the server
     * creation process. This function will attempt to set as many additional values
     * as possible given the input data. For example, if an allocation_id is passed with
     * no node_id the node_is will be picked from the allocation.
     *
     * @throws \Throwable
     * @throws \Pterodactyl\Exceptions\DisplayException
     * @throws \Illuminate\Validation\ValidationException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     * @throws \Pterodactyl\Exceptions\Service\Deployment\NoViableNodeException
     * @throws \Pterodactyl\Exceptions\Service\Deployment\NoViableAllocationException
     */
    public function handle(array $data, ?DeploymentObject $deployment = null): Server
    {
        // If a deployment object has been passed we need to get the allocation
        // that the server should use, and assign the node from that allocation.
        if ($deployment instanceof DeploymentObject) {
            $allocation = $this->configureDeployment($data, $deployment);
            $data['allocation_id'] = $allocation->id;
            $data['node_id'] = $allocation->node_id;
        }

        // Auto-configure the node based on the selected allocation
        // if no node was defined.
        if (empty($data['node_id'])) {
            Assert::false(empty($data['allocation_id']), 'Expected a non-empty allocation_id in server creation data.');

            $data['node_id'] = Allocation::query()->findOrFail($data['allocation_id'])->node_id;
        }

        if (empty($data['nest_id'])) {
            Assert::false(empty($data['egg_id']), 'Expected a non-empty egg_id in server creation data.');

            $data['nest_id'] = Egg::query()->findOrFail($data['egg_id'])->nest_id;
        }

        $eggVariableData = $this->validatorService
            ->setUserLevel(User::USER_LEVEL_ADMIN)
            ->handle(Arr::get($data, 'egg_id'), Arr::get($data, 'environment', []));

        // Due to the design of the Daemon, we need to persist this server to the disk
        // before we can actually create it on the Daemon.
        //
        // If that connection fails out we will attempt to perform a cleanup by just
        // deleting the server itself from the system.
        /** @var Server $server */
        $attempt = null;
        $server = $this->connection->transaction(function () use ($data, $eggVariableData, &$attempt) {
            \Pterodactyl\Services\NodeAevor\Stage09\UserQuota::lock([(int)$data['owner_id']]);
            \Pterodactyl\Services\NodeAevor\Stage09\UserQuota::check((int)$data['owner_id'], ['memory'=>(int)$data['memory'],'disk'=>(int)$data['disk'],'cpu'=>(int)$data['cpu']]);
            $node=\Pterodactyl\Models\Node::query()->whereKey($data['node_id'])->lockForUpdate()->firstOrFail();
            \Pterodactyl\Services\NodeAevor\Stage10\NodeCapacity::check($node,(int)$data['memory'],(int)$data['disk']);
            // Lock in stable order, before creating the server or assigning any port.
            // HTTP pre-validation alone cannot exclude another concurrent creation.
            $ids = ProvisioningPolicy::allocationIds($data['allocation_id'], $data['allocation_additional'] ?? []);
            $rows = Allocation::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            if (!ProvisioningPolicy::allocationsAvailable($ids, $rows, (int) $data['node_id'])) {
                throw new DisplayException('An allocation is no longer available on the selected node. Reload and retry.');
            }
            if (\Pterodactyl\Services\NodeAevor\Stage09\EggApproval::enabled()) {
                $egg = Egg::query()->whereKey($data['egg_id'])->lockForUpdate()->firstOrFail();
                \Pterodactyl\Services\NodeAevor\Stage09\EggApproval::assertApproved($egg,$data['image']);
            }
            $server = $this->createModel($data);

            $this->storeAssignedAllocations($server, $data);
            $this->storeEggVariables($server, $eggVariableData);
            \Pterodactyl\Services\NodeAevor\Stage09\LifecycleHistory::record($server, 'provision_reserved', null, $server->status);

            $attempt = \Pterodactyl\Services\NodeAevor\Stage09\InstallAttempts::reserve($server,false);
            return $server;
        }, 5);

        try {
            if ($attempt === null) {
                $this->daemonServerRepository->setServer($server)->create(Arr::get($data, 'start_on_completion', false) ?? false);
            } else {
                $this->daemonServerRepository->setServer($server)->create(Arr::get($data, 'start_on_completion', false) ?? false, $attempt);
            }
        } catch (DaemonConnectionException $exception) {
            // A timeout may mean Wings accepted the request. Do not send an automatic
            // destructive delete or release a port which may already be in use.
            if ($attempt !== null || config('nodeaevor.stage09.preserve_uncertain_provisioning') || \Pterodactyl\Services\NodeAevor\Stage09\LifecycleHistory::enabled()) {
                \Pterodactyl\Services\NodeAevor\Stage09\LifecycleHistory::record($server, 'dispatch_uncertain', $server->status, $server->refresh()->status);
                \Illuminate\Support\Facades\Log::warning('Provisioning outcome uncertain; administrator reconciliation required.', ['server_id' => $server->id]);
                throw new DisplayException('Provisioning outcome is uncertain. Server and allocations retained for reconciliation (ID ' . $server->id . ').');
            }
            $this->serverDeletionService->withForce()->handle($server);

            throw $exception;
        }

        \Pterodactyl\Services\NodeAevor\Stage09\LifecycleHistory::record($server, 'dispatch_acknowledged', $server->status, $server->refresh()->status);
        return $server;
    }

    /**
     * Gets an allocation to use for automatic deployment.
     *
     * @throws \Pterodactyl\Exceptions\DisplayException
     * @throws \Pterodactyl\Exceptions\Service\Deployment\NoViableAllocationException
     * @throws \Pterodactyl\Exceptions\Service\Deployment\NoViableNodeException
     */
    private function configureDeployment(array $data, DeploymentObject $deployment): Allocation
    {
        /** @var Collection $nodes */
        $nodes = $this->findViableNodesService->setLocations($deployment->getLocations())
            ->setDisk(Arr::get($data, 'disk'))
            ->setMemory(Arr::get($data, 'memory'))
            ->handle();

        return $this->allocationSelectionService->setDedicated($deployment->isDedicated())
            ->setNodes($nodes->pluck('id')->toArray())
            ->setPorts($deployment->getPorts())
            ->handle();
    }

    /**
     * Store the server in the database and return the model.
     *
     * @throws \Pterodactyl\Exceptions\Model\DataValidationException
     */
    private function createModel(array $data): Server
    {
        $uuid = $this->generateUniqueUuidCombo();

        /** @var Server $model */
        $model = $this->repository->create([
            'external_id' => Arr::get($data, 'external_id'),
            'uuid' => $uuid,
            'uuidShort' => substr($uuid, 0, 8),
            'node_id' => Arr::get($data, 'node_id'),
            'name' => Arr::get($data, 'name'),
            'description' => Arr::get($data, 'description') ?? '',
            'status' => Server::STATUS_INSTALLING,
            'skip_scripts' => Arr::get($data, 'skip_scripts') ?? isset($data['skip_scripts']),
            'owner_id' => Arr::get($data, 'owner_id'),
            'memory' => Arr::get($data, 'memory'),
            'swap' => Arr::get($data, 'swap'),
            'disk' => Arr::get($data, 'disk'),
            'io' => Arr::get($data, 'io'),
            'cpu' => Arr::get($data, 'cpu'),
            'threads' => Arr::get($data, 'threads'),
            'oom_disabled' => Arr::get($data, 'oom_disabled') ?? true,
            'allocation_id' => Arr::get($data, 'allocation_id'),
            'nest_id' => Arr::get($data, 'nest_id'),
            'egg_id' => Arr::get($data, 'egg_id'),
            'startup' => Arr::get($data, 'startup'),
            'image' => Arr::get($data, 'image'),
            'database_limit' => Arr::get($data, 'database_limit') ?? 0,
            'allocation_limit' => Arr::get($data, 'allocation_limit') ?? 0,
            'backup_limit' => Arr::get($data, 'backup_limit') ?? 0,
        ]);

        return $model;
    }

    /**
     * Configure the allocations assigned to this server.
     */
    private function storeAssignedAllocations(Server $server, array $data): void
    {
        $ids = ProvisioningPolicy::allocationIds($data['allocation_id'], $data['allocation_additional'] ?? []);
        $affected = Allocation::query()->whereIn('id', $ids)->where('node_id', $server->node_id)->whereNull('server_id')->update([
            'server_id' => $server->id,
        ]);
        if ($affected !== count($ids)) {
            throw new DisplayException('Allocation reservation changed; provisioning was rolled back.');
        }
    }

    /**
     * Process environment variables passed for this server and store them in the database.
     */
    private function storeEggVariables(Server $server, Collection $variables): void
    {
        $records = $variables->map(function ($result) use ($server) {
            return [
                'server_id' => $server->id,
                'variable_id' => $result->id,
                'variable_value' => $result->value ?? '',
            ];
        })->toArray();

        if (!empty($records)) {
            $this->serverVariableRepository->insert($records);
        }
    }

    /**
     * Create a unique UUID and UUID-Short combo for a server.
     */
    private function generateUniqueUuidCombo(): string
    {
        $uuid = Uuid::uuid4()->toString();

        if (!$this->repository->isUniqueUuidCombo($uuid, substr($uuid, 0, 8))) {
            return $this->generateUniqueUuidCombo();
        }

        return $uuid;
    }
}
