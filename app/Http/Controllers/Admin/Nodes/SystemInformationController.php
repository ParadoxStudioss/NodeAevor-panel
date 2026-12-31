<?php

namespace Pterodactyl\Http\Controllers\Admin\Nodes;

use Illuminate\Support\Str;
use Pterodactyl\Services\NodeAevor\Stage11\Monitor;
use Pterodactyl\Services\NodeAevor\Stage11\Probe;
use Pterodactyl\Services\NodeAevor\Stage12\AdminNodeMetrics;
use Pterodactyl\Models\Node;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Repositories\Wings\DaemonConfigurationRepository;

class SystemInformationController extends Controller
{
    /**
     * SystemInformationController constructor.
     */
    public function __construct(private DaemonConfigurationRepository $repository)
    {
    }

    /**
     * Returns system information from the Daemon.
     *
     * @throws \Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException
     */
    public function __invoke(Node $node): JsonResponse
    {
        $data = $this->repository->setNode($node)->getSystemInformation();

        return new JsonResponse([
            'version' => $data['version'] ?? '',
            'nodeaevor_metrics' => AdminNodeMetrics::for($node, $data['nodeaevor_host_telemetry'] ?? null),
            'system' => [
                'type' => Str::title($data['os'] ?? 'Unknown'),
                'arch' => $data['architecture'] ?? '--',
                'release' => $data['kernel_version'] ?? '--',
                'cpus' => (int) ($data['cpu_count'] ?? 0),
            ],
        ], 200, ['Cache-Control' => 'private, no-store']);
    }

    /** An explicit administrator action, using the scheduler's lock, binding and backoff. */
    public function sample(Node $node, Monitor $monitor, Probe $probe): JsonResponse
    {
        abort_unless(Monitor::enabled() && $node->scheme === 'https', 409);
        if (AdminNodeMetrics::for($node)['can_sample']) {
            $monitor->poll($node->id, $probe);
        }

        return $this->__invoke($node->refresh());
    }
}
