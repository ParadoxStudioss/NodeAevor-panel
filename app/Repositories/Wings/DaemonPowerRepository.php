<?php

namespace Pterodactyl\Repositories\Wings;

use Webmozart\Assert\Assert;
use Pterodactyl\Models\Server;
use Psr\Http\Message\ResponseInterface;
use GuzzleHttp\Exception\TransferException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * @method \Pterodactyl\Repositories\Wings\DaemonPowerRepository setNode(\Pterodactyl\Models\Node $node)
 * @method \Pterodactyl\Repositories\Wings\DaemonPowerRepository setServer(\Pterodactyl\Models\Server $server)
 */
class DaemonPowerRepository extends DaemonRepository
{
    /**
     * Sends a power action to the server instance.
     *
     * @throws DaemonConnectionException
     */
    public function send(string $action, bool $strictTls = false): ResponseInterface
    {
        Assert::isInstanceOf($this->server, Server::class);
        if($strictTls&&$this->node->scheme!=='https')throw new \RuntimeException('Verified HTTPS Wings is required.');

        try {
            $response = $this->getHttpClient()->post(
                sprintf('/api/servers/%s/power', $this->server->uuid),
                ['json' => ['action' => $action]] + ($strictTls ? ['verify'=>true,'allow_redirects'=>false,'timeout'=>12,'connect_timeout'=>4] : [])
            );
            if ($strictTls && $response->getStatusCode() !== 202) throw new \RuntimeException('Unexpected power response; acceptance is not confirmed.');
            return $response;
        } catch (TransferException $exception) {
            throw new DaemonConnectionException($exception);
        }
    }
}
