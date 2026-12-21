<?php

namespace Pterodactyl\Http\Controllers\Admin\Servers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Pterodactyl\Enum\JwtScope;
use Pterodactyl\Models\Server;
use Illuminate\Http\RedirectResponse;
use Prologue\Alerts\AlertsMessageBag;
use Pterodactyl\Models\ServerTransfer;
use Illuminate\Database\ConnectionInterface;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\Nodes\NodeJWTService;
use Pterodactyl\Repositories\Eloquent\NodeRepository;
use Pterodactyl\Repositories\Wings\DaemonTransferRepository;
use Pterodactyl\Contracts\Repository\AllocationRepositoryInterface;

class ServerTransferController extends Controller
{
    /**
     * ServerTransferController constructor.
     */
    public function __construct(
        private AlertsMessageBag $alert,
        private AllocationRepositoryInterface $allocationRepository,
        private ConnectionInterface $connection,
        private DaemonTransferRepository $daemonTransferRepository,
        private NodeJWTService $nodeJWTService,
        private NodeRepository $nodeRepository,
    ) {
    }

    /**
     * Starts a transfer of a server to a new node.
     *
     * @throws \Throwable
     */
    public function transfer(Request $request, Server $server): RedirectResponse
    {
        $validatedData = $request->validate([
            'node_id' => 'required|integer|exists:nodes,id',
            'allocation_id' => 'required|integer|exists:allocations,id',
            'allocation_additional' => 'nullable|array|max:1024',
            'allocation_additional.*' => 'integer|distinct|exists:allocations,id',
        ]);
        $result=app(\Pterodactyl\Services\NodeAevor\Stage10\TransferDispatch::class)->start($server,$validatedData,$request->user()?->id);
        if($result['state']==='uncertain')$this->alert->warning('Transfer dispatch outcome is uncertain. Reservations retained; do not retry before reconciliation.')->flash();
        else $this->alert->success(trans('admin/server.alerts.transfer_started'))->flash();
        return redirect()->route('admin.servers.view.manage',$server->id);
    }
}
