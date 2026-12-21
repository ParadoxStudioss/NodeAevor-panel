<?php

namespace Pterodactyl\Http\Controllers\Api\Client\Servers;

use Pterodactyl\Models\Server;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Allocation;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Repositories\Eloquent\ServerRepository;
use Pterodactyl\Transformers\Api\Client\AllocationTransformer;
use Pterodactyl\Http\Controllers\Api\Client\ClientApiController;
use Pterodactyl\Services\Allocations\FindAssignableAllocationService;
use Pterodactyl\Http\Requests\Api\Client\Servers\Network\GetNetworkRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Network\NewAllocationRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Network\DeleteAllocationRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Network\UpdateAllocationRequest;
use Pterodactyl\Http\Requests\Api\Client\Servers\Network\SetPrimaryAllocationRequest;

class NetworkAllocationController extends ClientApiController
{
    /**
     * NetworkAllocationController constructor.
     */
    public function __construct(
        protected readonly ConnectionInterface $connection,
        private FindAssignableAllocationService $assignableAllocationService,
        private ServerRepository $serverRepository,
    ) {
        parent::__construct();
    }

    /**
     * Lists all the allocations available to a server and whether
     * they are currently assigned as the primary for this server.
     */
    public function index(GetNetworkRequest $request, Server $server): array
    {
        return $this->fractal->collection(\Pterodactyl\Services\NodeAevor\Stage08\ResourceScope::query($request->user(), $server, 'allocation')->get())
            ->transformWith($this->getTransformer(AllocationTransformer::class))
            ->toArray();
    }

    /**
     * Set the primary allocation for a server.
     *
     * @throws \Pterodactyl\Exceptions\Model\DataValidationException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function update(UpdateAllocationRequest $request, Server $server, Allocation $allocation): array
    {
        [$allocation, $original] = $this->connection->transaction(function () use ($request, $server, $allocation) {
            $current = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            if ($current->transfer()->exists()) throw new DisplayException('Allocation changes are blocked during a transfer.');
            $candidate = $current->allocations()->where('node_id',$current->node_id)->whereKey($allocation->id)->lockForUpdate()->firstOrFail();
            $original = $candidate->notes;
            $candidate->forceFill(['notes' => $request->input('notes')])->saveOrFail();

            return [$candidate, $original];
        });

        if ($original !== $allocation->notes) {
            Activity::event('server:allocation.notes')
                ->subject($allocation)
                ->property(['allocation' => $allocation->toString(), 'old' => $original, 'new' => $allocation->notes])
                ->log();
        }

        return $this->fractal->item($allocation)
            ->transformWith($this->getTransformer(AllocationTransformer::class))
            ->toArray();
    }

    /**
     * Set the primary allocation for a server.
     *
     * @throws \Pterodactyl\Exceptions\Model\DataValidationException
     * @throws \Pterodactyl\Exceptions\Repository\RecordNotFoundException
     */
    public function setPrimary(SetPrimaryAllocationRequest $request, Server $server, Allocation $allocation): array
    {
        $this->connection->transaction(function () use ($server, $allocation) {
            $current = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            if ($current->transfer()->exists()) throw new DisplayException('Allocation changes are blocked during a transfer.');
            $candidate = $current->allocations()->where('node_id',$current->node_id)->whereKey($allocation->id)->lockForUpdate()->firstOrFail();
            $this->serverRepository->update($current->id, ['allocation_id' => $candidate->id]);
        });

        Activity::event('server:allocation.primary')
            ->subject($allocation)
            ->property('allocation', $allocation->toString())
            ->log();

        return $this->fractal->item($allocation)
            ->transformWith($this->getTransformer(AllocationTransformer::class))
            ->toArray();
    }

    /**
     * Set the notes for the allocation for a server.
     *s.
     *
     * @throws DisplayException
     */
    public function store(NewAllocationRequest $request, Server $server): array
    {
        $allocation = Activity::event('server:allocation.create')->transaction(function ($log) use ($server) {
            $server = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            if ($server->transfer()->exists()) throw new DisplayException('Allocation changes are blocked during a transfer.');
            // Serialize automatic port creation across servers sharing a node.
            \Pterodactyl\Models\Node::query()->whereKey($server->node_id)->lockForUpdate()->firstOrFail();
            if ($server->allocations()->count() >= $server->allocation_limit) {
                throw new DisplayException('Cannot assign additional allocations to this server: limit has been reached.');
            }

            $allocation = $this->assignableAllocationService->handle($server);

            $log->subject($allocation)->property('allocation', $allocation->toString());

            return $allocation;
        });

        return $this->fractal->item($allocation)
            ->transformWith($this->getTransformer(AllocationTransformer::class))
            ->toArray();
    }

    /**
     * Delete an allocation from a server.
     *
     * @throws DisplayException
     */
    public function delete(DeleteAllocationRequest $request, Server $server, Allocation $allocation): JsonResponse
    {
        $this->connection->transaction(function () use ($server, $allocation) {
            $current = Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            if ($current->transfer()->exists()) throw new DisplayException('Allocation changes are blocked during a transfer.');
            $candidate = $current->allocations()->where('node_id',$current->node_id)->whereKey($allocation->id)->lockForUpdate()->firstOrFail();
            if (empty($current->allocation_limit)) {
                throw new DisplayException('You cannot delete allocations for this server: no allocation limit is set.');
            }
            if ($candidate->id === $current->allocation_id || $current->allocations()->count() <= 1) {
                throw new DisplayException('You cannot delete the primary or last allocation for this server.');
            }
            $candidate->forceFill(['notes' => null, 'server_id' => null])->saveOrFail();
        });

        Activity::event('server:allocation.delete')
            ->subject($allocation)
            ->property('allocation', $allocation->toString())
            ->log();

        return new JsonResponse([], JsonResponse::HTTP_NO_CONTENT);
    }
}
