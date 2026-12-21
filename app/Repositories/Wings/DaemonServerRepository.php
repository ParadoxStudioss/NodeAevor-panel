<?php

namespace Pterodactyl\Repositories\Wings;

use Webmozart\Assert\Assert;
use Pterodactyl\Models\Server;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\TransferException;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;

/**
 * @method \Pterodactyl\Repositories\Wings\DaemonServerRepository setNode(\Pterodactyl\Models\Node $node)
 * @method \Pterodactyl\Repositories\Wings\DaemonServerRepository setServer(\Pterodactyl\Models\Server $server)
 */
class DaemonServerRepository extends DaemonRepository
{
    /**
     * Returns details about a server from the Daemon instance.
     *
     * @throws DaemonConnectionException
     */
    public function getDetails(): array
    {
        Assert::isInstanceOf($this->server, Server::class);

        try {
            $response = $this->getHttpClient()->get(
                sprintf('/api/servers/%s', $this->server->uuid)
            );
        } catch (TransferException $exception) {
            throw new DaemonConnectionException($exception, false);
        }

        return json_decode($response->getBody()->__toString(), true);
    }

    /** Bounded TLS-only server metrics for remote MCP; never forward full daemon/server configuration. */
    public function mcpResources():array
    {
        Assert::isInstanceOf($this->server,Server::class);
        if($this->node->scheme!=='https')throw new \RuntimeException('Verified HTTPS Wings is required.');
        $response=$this->getHttpClient()->get('/api/servers/'.$this->server->uuid,[
            'verify'=>true,'allow_redirects'=>false,'stream'=>true,'timeout'=>8,'connect_timeout'=>3,
        ]);
        if($response->getStatusCode()!==200)throw new \RuntimeException('Unexpected metrics response.');
        $body=$response->getBody();$raw='';
        try{
            while(!$body->eof()&&strlen($raw)<=65536){
                $chunk=$body->read(min(8192,65537-strlen($raw)));if($chunk===''&&!$body->eof())throw new \RuntimeException('Incomplete metrics.');
                $raw.=$chunk;
            }
            if(strlen($raw)>65536||!$body->eof())throw new \RuntimeException('Metrics response exceeded limit.');
            return json_decode($raw,true,12,JSON_THROW_ON_ERROR);
        }finally{$body->close();}
    }

    /** Fetch a bounded copy of the existing daemon log tail, not an unbounded archive. */
    public function consoleTail(): array
    {
        Assert::isInstanceOf($this->server, Server::class);
        $response=$this->getHttpClient()->get('/api/servers/'.$this->server->uuid.'/logs',[
            'query'=>['size'=>100], 'stream'=>true, 'allow_redirects'=>false, 'timeout'=>12, 'connect_timeout'=>4,
        ]);
        $body=$response->getBody();$raw='';
        try {
            while(!$body->eof() && strlen($raw)<=524288) {
                $chunk=$body->read(min(65536,524289-strlen($raw)));
                if($chunk===''&&!$body->eof())throw new \RuntimeException('Incomplete log response.');
                $raw.=$chunk;
            }
            if(strlen($raw)>524288||!$body->eof())throw new \RuntimeException('Log response too large.');
            $data=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
            $lines=$data['data']??[];
            if($lines===null)$lines=[];
            if(!is_array($lines)||!array_is_list($lines)||count($lines)>500)throw new \RuntimeException('Invalid log response.');
            foreach($lines as $line)if(!is_string($line))throw new \RuntimeException('Invalid log response.');
            return array_slice($lines,-100);
        } finally { $body->close(); }
    }

    /** Bounded read-only Minecraft status observation, no caller-selected endpoint. */
    public function minecraftStatus(): ?array
    {
        Assert::isInstanceOf($this->server, Server::class);
        $response=$this->getHttpClient()->get('/api/servers/'.$this->server->uuid.'/nodeaevor/minecraft/status',[
            'timeout'=>6,'connect_timeout'=>2,'allow_redirects'=>false,'stream'=>true,
        ]);
        $body=$response->getBody();
        try { $raw=$body->read(4097); if(strlen($raw)>4096||!$body->eof())return null; return json_decode($raw,true,8,JSON_THROW_ON_ERROR); }
        finally { $body->close(); }
    }

    /** Trusted node-authenticated snapshot-only preparation. No arbitrary filesystem or runtime input. */
    public function minecraftPreparation(string $attempt, ?string $plan = null, bool $reconcile = false): ?array
    {
        Assert::isInstanceOf($this->server, Server::class);
        if(!\Pterodactyl\Services\NodeAevor\Stage17\PreparationPolicy::attempt($attempt))throw new \InvalidArgumentException('Invalid preparation attempt.');
        $base='/api/servers/'.$this->server->uuid.'/nodeaevor/minecraft/prepare';
        $options=['timeout'=>$reconcile?130:8,'connect_timeout'=>3,'allow_redirects'=>false,'verify'=>true,'stream'=>true];
        if($plan!==null){
            if(!\Pterodactyl\Services\NodeAevor\Stage17\PreparationPolicy::digest($plan)||$reconcile)throw new \InvalidArgumentException('Invalid preparation plan.');
            $response=$this->getHttpClient()->post($base,$options+['json'=>['attempt'=>$attempt,'plan_digest'=>$plan,'confirm_stop'=>true]]);
        }elseif($reconcile){$response=$this->getHttpClient()->post($base.'/'.$attempt.'/reconcile',$options);$response->getBody()->close();return null;}
        else{$response=$this->getHttpClient()->get($base.'/'.$attempt,$options);}
        $body=$response->getBody();
        try{$raw='';while(!$body->eof()&&strlen($raw)<=4096){$chunk=$body->read(4097-strlen($raw));if($chunk===''&&!$body->eof())throw new \RuntimeException('Incomplete preparation response.');$raw.=$chunk;}if(strlen($raw)>4096||!$body->eof())throw new \RuntimeException('Oversized preparation response.');return json_decode($raw,true,8,JSON_THROW_ON_ERROR);}
        finally{$body->close();}
    }

    /** Node-authenticated reviewed cutover; no arbitrary volume paths. */
    public function minecraftCutover(string $attempt,?array $receipt=null,bool $recover=false,bool $commitRuntime=false):?array
    {
        Assert::isInstanceOf($this->server,Server::class);
        if(!\Pterodactyl\Services\NodeAevor\Stage17\PreparationPolicy::attempt($attempt)||($receipt!==null&&$recover))throw new \InvalidArgumentException('Invalid live attempt.');
        $base='/api/servers/'.$this->server->uuid.'/nodeaevor/minecraft/cutover';$opts=['timeout'=>$recover?310:8,'connect_timeout'=>3,'allow_redirects'=>false,'verify'=>true,'stream'=>true];
        if($receipt!==null)$response=$this->getHttpClient()->post($base,$opts+['json'=>['receipt'=>$receipt,'confirm_isolated_maintenance'=>true]]);
        elseif($recover){$response=$this->getHttpClient()->post($base.'/'.$attempt.'/reconcile'.($commitRuntime?'?commit_runtime=true':''),$opts);$response->getBody()->close();return null;}
        else $response=$this->getHttpClient()->get($base.'/'.$attempt,$opts);
        $body=$response->getBody();try{$raw='';while(!$body->eof()&&strlen($raw)<=4096){$chunk=$body->read(4097-strlen($raw));if($chunk===''&&!$body->eof())throw new \RuntimeException('Incomplete cutover receipt.');$raw.=$chunk;}if(strlen($raw)>4096||!$body->eof())throw new \RuntimeException('Oversized cutover receipt.');return json_decode($raw,true,8,JSON_THROW_ON_ERROR);}finally{$body->close();}
    }

    /**
     * Creates a new server on the Wings daemon.
     *
     * @throws DaemonConnectionException
     */
    public function create(bool $startOnCompletion = true, ?string $attempt = null): void
    {
        Assert::isInstanceOf($this->server, Server::class);

        try {
            $this->getHttpClient()->post('/api/servers', [
                'headers' => $attempt === null ? [] : ['X-NodeAevor-Install-Attempt'=>$attempt],
                'json' => [
                    'uuid' => $this->server->uuid,
                    'start_on_completion' => $startOnCompletion,
                ],
            ]);
        } catch (GuzzleException $exception) {
            throw new DaemonConnectionException($exception);
        }
    }

    /**
     * Triggers a server sync on Wings.
     *
     * @throws DaemonConnectionException
     */
    public function sync(): void
    {
        Assert::isInstanceOf($this->server, Server::class);

        try {
            $this->getHttpClient()->post("/api/servers/{$this->server->uuid}/sync");
        } catch (GuzzleException $exception) {
            throw new DaemonConnectionException($exception);
        }
    }

    /**
     * Delete a server from the daemon, forcibly if passed.
     *
     * @throws DaemonConnectionException
     */
    public function delete(): void
    {
        Assert::isInstanceOf($this->server, Server::class);

        try {
            $this->getHttpClient()->delete('/api/servers/' . $this->server->uuid);
        } catch (TransferException $exception) {
            throw new DaemonConnectionException($exception);
        }
    }

    /**
     * Reinstall a server on the daemon.
     *
     * @throws DaemonConnectionException
     */
    public function reinstall(?string $attempt = null): void
    {
        Assert::isInstanceOf($this->server, Server::class);

        try {
            $this->getHttpClient()->post(sprintf(
                '/api/servers/%s/reinstall',
                $this->server->uuid
            ), ['headers'=>$attempt === null ? [] : ['X-NodeAevor-Install-Attempt'=>$attempt]]);
        } catch (TransferException $exception) {
            throw new DaemonConnectionException($exception);
        }
    }

    /**
     * Requests the daemon to create a full archive of the server. Once the daemon is finished
     * they will send a POST request to "/api/remote/servers/{uuid}/archive" with a boolean.
     *
     * @throws DaemonConnectionException
     */
    public function requestArchive(): void
    {
        Assert::isInstanceOf($this->server, Server::class);

        try {
            $this->getHttpClient()->post(sprintf(
                '/api/servers/%s/archive',
                $this->server->uuid
            ));
        } catch (TransferException $exception) {
            throw new DaemonConnectionException($exception);
        }
    }

    /**
     * Revokes a single user's JTI by using their ID. This is simply a helper function to
     * make it easier to revoke tokens on the fly. This ensures that the JTI key is formatted
     * correctly and avoids any costly mistakes in the codebase.
     *
     * @deprecated
     * @see \Pterodactyl\Repositories\Wings\DaemonRevocationRepository::deauthorize()
     *
     * @throws DaemonConnectionException
     */
    public function revokeUserJTI(int $id): void
    {
        Assert::isInstanceOf($this->server, Server::class);

        $this->revokeJTIs([md5($id . $this->server->uuid)]);
    }

    /**
     * Revokes an array of JWT JTI's by marking any token generated before the current time on
     * the Wings instance as being invalid.
     *
     * @throws DaemonConnectionException
     */
    protected function revokeJTIs(array $jtis): void
    {
        Assert::isInstanceOf($this->server, Server::class);

        try {
            $this->getHttpClient()
                ->post(sprintf('/api/servers/%s/ws/deny', $this->server->uuid), [
                    'json' => ['jtis' => $jtis],
                ]);
        } catch (TransferException $exception) {
            throw new DaemonConnectionException($exception);
        }
    }
}
