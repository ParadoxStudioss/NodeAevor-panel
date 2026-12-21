<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\{Server,User,ServerVariable};
use Pterodactyl\Services\Servers\ServerConfigurationStructureService;
use Pterodactyl\Services\Eggs\EggConfigurationService;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Services\NodeAevor\Stage16\{VersionPlans,PlanPolicy};
final class LiveCutovers {
    public const TABLE='nodeaevor_minecraft_cutovers';
    /** Call under the server row lock before independent startup/image edits. */
    public static function assertConfigurationUnlocked(Server $server):void {
        if(\Illuminate\Support\Facades\Schema::hasTable(self::TABLE)&&DB::table(self::TABLE)->where('server_id',$server->id)->whereIn('state',LiveCutoverPolicy::ACTIVE)->exists())throw new \Pterodactyl\Exceptions\DisplayException('Minecraft cutover configuration is locked until reconciliation.');
    }
    public function __construct(private VersionPlans $plans,private DaemonServerRepository $daemon){}
    public function start(string $raw):object {
        if(!config('nodeaevor.stage17.live'))throw new \RuntimeException('Live cutovers disabled.');
        $a=LiveCutoverPolicy::attestation($raw,(string)config('nodeaevor.stage17.offline_key'),time());
        $prep=DB::table(Preparations::TABLE)->where('attempt',$a['preparation'])->where('state','snapshot_ready')->first()??throw new \RuntimeException('Verified preparation required.');
        if($prep->plan_digest!==$a['plan_digest']||$prep->server_uuid!==$a['server_uuid']||$prep->inventory_sha256!==$a['before'])throw new \RuntimeException('Snapshot binding mismatch.');
        $server=Server::query()->findOrFail($prep->server_id);$actor=User::query()->findOrFail($prep->actor_id);
        if((int)$actor->id!==(int)$server->owner_id||(int)$server->node_id!==(int)$prep->node_id||$server->uuid!==$prep->server_uuid)throw new \RuntimeException('Owner or node changed.');
        $review=$this->plans->offlineContract($actor,$server,$prep->plan_id);$runtime=$this->transition($server,$review['contract']);
        if(($a['before']===$a['after'])!==($review['contract']['action']==='java-change'))throw new \RuntimeException('Configuration-only attestation mismatch.');
        if(isset($runtime['runtime_patch'])){$runtime['runtime_patch']=json_encode($runtime['runtime_patch'],JSON_THROW_ON_ERROR);$runtime['runtime_revision']=$review['contract']['revision'];}
        if($review['uuid']!==$a['server_uuid']||!hash_equals($review['contract']['plan_digest'],$a['plan_digest']))throw new \RuntimeException('Plan changed.');
        $row=DB::transaction(function()use($a,$prep,$server,$actor,$runtime){
            $fresh=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();$owner=User::query()->findOrFail($actor->id);$this->validate($fresh,$owner,$prep->plan_id,$a['plan_digest'],(int)$prep->node_id);
            if($a['expires']<=time()||DB::table(self::TABLE)->where('server_id',$fresh->id)->whereIn('state',LiveCutoverPolicy::ACTIVE)->exists())throw new \RuntimeException('Expired review or unresolved cutover.');
            if(DB::table(Preparations::TABLE)->where('server_id',$fresh->id)->whereIn('state',['preparing','dispatching','unknown'])->exists())throw new \RuntimeException('Unresolved snapshot preparation.');
            DB::table(self::TABLE)->insert(array_intersect_key($a,array_flip(['attempt','preparation','plan_digest','server_uuid','before','after']))+$runtime+['plan_id'=>$prep->plan_id,'server_id'=>$fresh->id,'node_id'=>$fresh->node_id,'actor_id'=>$owner->id,'state'=>'dispatching','created_at'=>time()]);return $this->row($a['attempt']);
        });
        try{$fresh=$this->server($row);$actor=User::query()->findOrFail($row->actor_id);$this->validate($fresh,$actor,$row->plan_id,$row->plan_digest,(int)$row->node_id);if($a['expires']<=time())throw new \RuntimeException('Expired review.');
            $request=array_intersect_key((array)$row,array_flip(['attempt','preparation','plan_digest','server_uuid','before','after','game','image']));if($row->runtime_patch!==null)$request['runtime_patch']=json_decode($row->runtime_patch,true,8,JSON_THROW_ON_ERROR);
            $body=$this->daemon->setServer($fresh)->minecraftCutover($row->attempt,$request);
            DB::table(self::TABLE)->where('attempt',$row->attempt)->where('state','dispatching')->update(LiveCutoverPolicy::projection($body??[],$row,time()));
        }catch(\Throwable $e){DB::table(self::TABLE)->where('attempt',$row->attempt)->where('state','dispatching')->update(['state'=>'unknown']);}
        return $this->row($row->attempt);
    }
    private function validate(Server $server,User $actor,string $id,string $digest,int $node):void {
        if((int)$actor->id!==(int)$server->owner_id||(int)$server->node_id!==$node)throw new \RuntimeException('Owner or node changed.');$targets=VersionPlans::guard($actor,$server);
        $p=DB::table(VersionPlans::TABLE)->where('id',$id)->where('actor_id',$actor->id)->where('server_id',$server->id)->where('state','reviewed')->first()??throw new \RuntimeException('Plan revoked.');
        if(!hash_equals($p->digest,$digest))throw new \RuntimeException('Plan changed.');$payload=json_decode($p->payload,true,64,JSON_THROW_ON_ERROR);PlanPolicy::check($payload,$digest,$actor->id,$server->id,VersionPlans::revision($server,$targets),time());$runtime=$this->transition($server,PlanPolicy::contract($payload));if(isset($runtime['runtime_patch']))abort_unless($actor->can('startup.docker-image',$server)&&$actor->can('startup.update',$server),403);
    }
    private function transition(Server $server,array $contract):array {
        if(!in_array($contract['action'],['version','java-change'],true))return LiveCutoverPolicy::runtime($contract);
        if(!config('nodeaevor.stage17.runtime_switch')||($contract['target']['egg_id']??null)!==$server->egg_id||!hash_equals((string)config('nodeaevor.stage17.runtime_startups.'.$server->egg_id),hash('sha256',$server->startup)))throw new \RuntimeException('A separately reviewed fixed direct-JAR startup and same egg are required.');
        return RuntimeTransition::derive($contract);
    }
    private function row(string $attempt):object {if(!PreparationPolicy::attempt($attempt))throw new \InvalidArgumentException('Invalid attempt.');return DB::table(self::TABLE)->where('attempt',$attempt)->first()??throw new \RuntimeException('Cutover not found.');}
    private function server(object $row):Server {$s=Server::query()->findOrFail($row->server_id);if($s->uuid!==$row->server_uuid||(int)$s->node_id!==(int)$row->node_id)throw new \RuntimeException('Node or server changed.');return $s;}
    public function refresh(string $attempt,bool $recover=false):object {
        $r=$this->row($attempt);$s=$this->server($r);if($recover){
            if($r->runtime_patch!==null)DB::transaction(function()use($attempt){$r=DB::table(self::TABLE)->where('attempt',$attempt)->lockForUpdate()->first();if($r->runtime_intent==='commit'||in_array($r->state,LiveCutoverPolicy::TERMINAL,true))throw new \RuntimeException('Committed or terminal runtime cannot be rolled back through this command.');DB::table(self::TABLE)->where('attempt',$attempt)->update(['runtime_intent'=>'rollback']);});
            $this->daemon->setServer($s)->minecraftCutover($attempt,null,true);
        }
        $body=$this->daemon->setServer($s)->minecraftCutover($attempt);
        return DB::transaction(function()use($attempt,$body){$r=DB::table(self::TABLE)->where('attempt',$attempt)->lockForUpdate()->first();$this->server($r);DB::table(self::TABLE)->where('attempt',$attempt)->update(LiveCutoverPolicy::projection($body??[],$r,time()));return $this->row($attempt);});
    }
    /** Commit only after the daemon reports a healthy, still-fenced target. The
     * database commit is durable before finalization is dispatched; a failed
     * acknowledgement can only repeat finalization, never the installer. */
    public function commitRuntime(string $attempt):object {
        $initial=$this->refresh($attempt);
        if($initial->runtime_patch===null||$initial->daemon_phase!=='healthy'||!in_array($initial->state,['finalization_pending','healthy'],true))throw new \RuntimeException('A healthy runtime transaction is required.');
        if($initial->state==='healthy'&&$initial->runtime_intent==='commit')return $initial;
        $server=DB::transaction(function()use($initial,$attempt){
            $s=Server::query()->whereKey($initial->server_id)->lockForUpdate()->firstOrFail();$r=DB::table(self::TABLE)->where('attempt',$attempt)->lockForUpdate()->first();
            if($r->runtime_intent==='rollback'||$r->daemon_phase!=='healthy'||$r->state!=='finalization_pending'||$r->server_uuid!==$s->uuid||(int)$r->node_id!==(int)$s->node_id||(int)$r->actor_id!==(int)$s->owner_id)throw new \RuntimeException('Runtime transaction ownership or phase changed.');
            $actor=User::query()->findOrFail($r->actor_id);$targets=VersionPlans::guard($actor,$s);abort_unless($actor->can('startup.docker-image',$s)&&$actor->can('startup.update',$s),403);
            $revision=VersionPlans::revision($s,$targets);
            if($r->runtime_intent==='commit'){if(!hash_equals((string)$r->committed_revision,$revision))throw new \RuntimeException('Committed configuration changed; reconcile manually.');return $s;}
            if(!hash_equals((string)$r->runtime_revision,$revision)||$r->observed_at<time()-300)throw new \RuntimeException('Original configuration or health evidence is stale.');
            $p=DB::table(VersionPlans::TABLE)->where('id',$r->plan_id)->where('server_id',$s->id)->where('actor_id',$actor->id)->where('state','reviewed')->lockForUpdate()->first()??throw new \RuntimeException('Plan revoked.');
            $plan=json_decode($p->payload,true,64,JSON_THROW_ON_ERROR);if(!hash_equals($r->plan_digest,$p->digest)||!hash_equals($p->digest,PlanPolicy::digest($plan)))throw new \RuntimeException('Plan digest changed.');
            $transition=$this->transition($s,PlanPolicy::contract($plan));
            if($transition['game']!==$r->game||$transition['image']!==$r->image||$transition['runtime_patch']!==json_decode($r->runtime_patch,true,8,JSON_THROW_ON_ERROR))throw new \RuntimeException('Runtime transition changed.');
            $structure=app(ServerConfigurationStructureService::class);$egg=app(EggConfigurationService::class);$before=$structure->handle($s);$process=$egg->handle($s);$expected=RuntimeTransition::expected($before,$transition);
            $vars=$s->variables()->get()->keyBy('env_variable');foreach($transition['runtime_patch']['variables'] as $v){$var=$vars->get($v['name']);if(!$var||!$var->user_viewable||!$var->user_editable||($var->server_value??$var->default_value)!==$v['before'])throw new \RuntimeException('Reviewed variable changed.');validator(['value'=>$v['after']],['value'=>$var->rules])->validate();if($v['before']!==$v['after'])ServerVariable::query()->updateOrCreate(['server_id'=>$s->id,'variable_id'=>$var->id],['variable_value'=>$v['after']]);}
            $s->forceFill(['image'=>$transition['image']])->saveOrFail();$s=$s->fresh();
            if(json_encode($structure->handle($s),JSON_THROW_ON_ERROR)!==json_encode($expected,JSON_THROW_ON_ERROR)||json_encode($egg->handle($s),JSON_THROW_ON_ERROR)!==json_encode($process,JSON_THROW_ON_ERROR))throw new \RuntimeException('Unexpected generated configuration change; transaction rolled back.');
            DB::table(self::TABLE)->where('attempt',$attempt)->update(['runtime_intent'=>'commit','committed_revision'=>VersionPlans::revision($s,VersionPlans::targets($s))]);return $s;
        });
        $this->daemon->setServer($server)->minecraftCutover($attempt,null,true,true);
        return $this->refresh($attempt);
    }

}
