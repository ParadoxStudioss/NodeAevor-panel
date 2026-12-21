<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;

use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\{Server,User};
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Services\NodeAevor\Stage16\{VersionPlans,PlanPolicy};

final class Preparations
{
    public const TABLE='nodeaevor_minecraft_preparations';
    public function __construct(private VersionPlans $plans,private DaemonServerRepository $daemon){}
    public function start(string $plan):object {
        if(!config('nodeaevor.stage17.prepare')||!PreparationPolicy::attempt($plan))throw new \InvalidArgumentException('Preparation disabled or invalid plan.');
        $row=DB::table(VersionPlans::TABLE)->where('id',$plan)->where('state','reviewed')->first()??throw new \RuntimeException('Approved plan required.');
        $actor=User::query()->findOrFail($row->actor_id);$server=Server::query()->findOrFail($row->server_id);
        if((int)$actor->id!==(int)$server->owner_id)throw new \RuntimeException('Owner-approved preparation required.');
        $review=$this->plans->offlineContract($actor,$server,$plan);
        $attempt=bin2hex(random_bytes(16));
        $job=DB::transaction(function()use($row,$actor,$server,$review,$attempt){
            $fresh=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();$owner=User::query()->findOrFail($actor->id);
            $targets=VersionPlans::guard($owner,$fresh);if((int)$fresh->owner_id!==(int)$owner->id)throw new \RuntimeException('Owner changed.');
            $approved=DB::table(VersionPlans::TABLE)->where('id',$row->id)->where('server_id',$fresh->id)->where('actor_id',$owner->id)->where('state','reviewed')->lockForUpdate()->first()??throw new \RuntimeException('Plan revoked.');
            $payload=json_decode($approved->payload,true,64,JSON_THROW_ON_ERROR);
            PlanPolicy::check($payload,$approved->digest,$owner->id,$fresh->id,VersionPlans::revision($fresh,$targets),time());
            if(!hash_equals($approved->digest,$review['contract']['plan_digest'])||$fresh->uuid!==$review['uuid']||$approved->digest!==$row->digest)throw new \RuntimeException('Plan changed.');
            if(config('nodeaevor.stage17.live')&&DB::table(LiveCutovers::TABLE)->where('server_id',$fresh->id)->whereIn('state',LiveCutoverPolicy::ACTIVE)->exists())throw new \RuntimeException('Reconcile the existing live cutover.');
            if(DB::table(self::TABLE)->where('server_id',$fresh->id)->whereIn('state',['dispatching','unknown','preparing'])->exists())throw new \RuntimeException('Reconcile the existing preparation before dispatch.');
            DB::table(self::TABLE)->insert(['attempt'=>$attempt,'plan_id'=>$approved->id,'plan_digest'=>$approved->digest,'server_id'=>$fresh->id,'server_uuid'=>$fresh->uuid,'node_id'=>$fresh->node_id,'actor_id'=>$owner->id,'state'=>'dispatching','created_at'=>time()]);
            return DB::table(self::TABLE)->where('attempt',$attempt)->first();
        });
        try {
            // Node auth is bound to the reviewed server's current node. No retries.
            $fresh=$this->server($job);$owner=User::query()->findOrFail($job->actor_id);
            $targets=VersionPlans::guard($owner,$fresh);
            $approved=DB::table(VersionPlans::TABLE)->where('id',$job->plan_id)->where('server_id',$fresh->id)->where('actor_id',$owner->id)->where('state','reviewed')->first()??throw new \RuntimeException('Plan revoked.');
            if((int)$fresh->owner_id!==(int)$owner->id||!hash_equals($approved->digest,$job->plan_digest))throw new \RuntimeException('Approval changed.');
            PlanPolicy::check(json_decode($approved->payload,true,64,JSON_THROW_ON_ERROR),$approved->digest,$owner->id,$fresh->id,VersionPlans::revision($fresh,$targets),time());
            $body=$this->daemon->setServer($fresh)->minecraftPreparation($attempt,$job->plan_digest);
            $projection=PreparationPolicy::project($body??[],$job,time(),true);
            DB::table(self::TABLE)->where('attempt',$attempt)->where('state','dispatching')->update($projection);
        }catch(\Throwable $e){DB::table(self::TABLE)->where('attempt',$attempt)->where('state','dispatching')->update(['state'=>'unknown']);}
        return $this->row($attempt);
    }
    private function row(string $attempt):object {
        if(!PreparationPolicy::attempt($attempt))throw new \InvalidArgumentException('Invalid attempt.');
        return DB::table(self::TABLE)->where('attempt',$attempt)->first()??throw new \RuntimeException('Preparation not found.');
    }
    private function server(object $row):Server {
        $server=Server::query()->findOrFail($row->server_id);
        if($server->uuid!==$row->server_uuid||(int)$server->node_id!==(int)$row->node_id)throw new \RuntimeException('Node or server binding changed.');
        return $server;
    }
    public function refresh(string $attempt,bool $reconcile=false):object {
        $row=$this->row($attempt);$server=$this->server($row);
        // Explicit operator review only. Never redispatch an uncertain preparation.
        if($reconcile)$this->daemon->setServer($server)->minecraftPreparation($attempt,null,true);
        $body=$this->daemon->setServer($server)->minecraftPreparation($attempt);
        return DB::transaction(function()use($row,$body,$attempt){
            $fresh=DB::table(self::TABLE)->where('attempt',$attempt)->lockForUpdate()->first();$this->server($fresh);
            DB::table(self::TABLE)->where('attempt',$attempt)->update(PreparationPolicy::project($body??[],$fresh,time()));return $this->row($attempt);
        });
    }
}
