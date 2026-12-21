<?php
declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\{Server,User};
use Pterodactyl\Services\NodeAevor\Stage16\{VersionPlans,PlanPolicy};
use Pterodactyl\Services\NodeAevor\Stage08\ReinstallBackupGuard;
/** Stage 8 publishes one exact preapproved request. A colocated trusted operator worker performs the phases. */
final class AutomaticUpdates {
    public const TABLE='nodeaevor_minecraft_automatic_updates';
    public function __construct(private VersionPlans $plans,private Preparations $preparations,private LiveCutovers $cutovers){}
    private static function policy(Server $server,string $name):array {if(!config('nodeaevor.stage17.automatic')||!config('nodeaevor.stage17.prepare')||!config('nodeaevor.stage17.live')||!preg_match('/^[A-Za-z0-9._-]{1,64}$/D',$name))throw new \RuntimeException('Automatic update disabled.');return AutomaticPolicy::registration(config('nodeaevor.stage17.automatic_policies.'.$server->uuid.'.'.$name),time());}
    public static function queue(Server $server,User $actor,string $name):void {
        if(!config('nodeaevor.stage17.automatic')||config('nodeaevor.stage17.automatic_policies.'.$server->uuid.'.'.$name)===null)return;
        $policy=self::policy($server,$name);$targets=VersionPlans::guard($actor,$server);
        if((int)$server->owner_id!==(int)$actor->id)throw new \RuntimeException('Owner-approved automatic update required.');
        $p=DB::table(VersionPlans::TABLE)->where('id',$policy['plan'])->where('server_id',$server->id)->where('actor_id',$actor->id)->where('state','reviewed')->lockForUpdate()->first()??throw new \RuntimeException('Exact reviewed plan required.');
        $payload=json_decode($p->payload,true,64,JSON_THROW_ON_ERROR);PlanPolicy::check($payload,$p->digest,$actor->id,$server->id,VersionPlans::revision($server,$targets),time());AutomaticPolicy::contract(PlanPolicy::contract($payload),$policy);
        DB::table(self::TABLE)->insertOrIgnore(['id'=>bin2hex(random_bytes(16)),'plan_id'=>$p->id,'plan_digest'=>$p->digest,'server_id'=>$server->id,'actor_id'=>$actor->id,'node_id'=>$server->node_id,'policy'=>$name,'state'=>'queued','created_at'=>time(),'updated_at'=>time()]);
    }
    private function row(string $id):object {if(!PreparationPolicy::attempt($id))throw new \InvalidArgumentException('Invalid automatic update ID.');return DB::table(self::TABLE)->where('id',$id)->first()??throw new \RuntimeException('Update not found.');}
    private function claim(string $id,string $from,string $to,array $extra=[]):void {if(DB::table(self::TABLE)->where('id',$id)->where('state',$from)->update(['state'=>$to,'updated_at'=>time()]+$extra)!==1)throw new \RuntimeException('Update phase changed; never redispatch.');}
    private function checked(object $row):array {
        $server=Server::query()->findOrFail($row->server_id);$actor=User::query()->findOrFail($row->actor_id);$policy=self::policy($server,$row->policy);
        if($policy['plan']!==$row->plan_id||(int)$server->owner_id!==(int)$actor->id||(int)$server->node_id!==(int)$row->node_id||!$actor->can('workflow.registered',$server)||!$actor->can('schedule.update',$server)||!$actor->can('backup.create',$server)||!$actor->can('backup.delete',$server))throw new \RuntimeException('Automatic update authority changed.');
        $review=$this->plans->offlineContract($actor,$server,$row->plan_id);if(!hash_equals($row->plan_digest,$review['contract']['plan_digest']))throw new \RuntimeException('Plan changed.');AutomaticPolicy::contract($review['contract'],$policy);if(in_array($review['contract']['action'],['version','java-change'],true)&&(!config('nodeaevor.stage17.runtime_switch')||($review['contract']['target']['egg_id']??null)!==$server->egg_id||!hash_equals((string)config('nodeaevor.stage17.runtime_startups.'.$server->egg_id),hash('sha256',$server->startup))))throw new \RuntimeException('Reviewed runtime switch is unavailable.');return [$server,$policy,$review['contract']];
    }
    public function next(int $node):?array {if(!config('nodeaevor.stage17.automatic')||$node<1)return null;$r=DB::table(self::TABLE)->where('node_id',$node)->where('state','queued')->orderBy('created_at')->first();return $r?['id'=>$r->id]:null;}
    public function step(string $id,int $node,string $phase,?string $attestation=null):array {
        $r=$this->row($id);if((int)$r->node_id!==$node||$node<1)throw new \RuntimeException('Wrong node.');
        if($phase==='review'){if(!in_array($r->state,['healthy','rolled_back','aborted','review_required'],true))$this->claim($id,$r->state,'review_required');return ['state'=>$this->row($id)->state];}
        if($phase==='prepare'){[$server]=$this->checked($r);DB::transaction(function()use($server,$id){$s=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();app(ReinstallBackupGuard::class)->assertFresh($s,'Automatic Minecraft update');$this->claim($id,'queued','preparation_dispatch');});$p=$this->preparations->start($r->plan_id);$this->claim($id,'preparation_dispatch','preparing',['preparation'=>$p->attempt]);return ['state'=>$p->state];}
        if($phase==='snapshot'&&$r->state==='preparing'){$p=$this->preparations->refresh($r->preparation);if($p->state==='snapshot_ready'){[$s,$policy,$contract]=$this->checked($r);$attempt=bin2hex(random_bytes(16));$e=AutomaticPolicy::envelope($contract,$policy,$s->uuid,$p->attempt,$attempt,$p->inventory_sha256,(string)config('nodeaevor.stage17.offline_key'),time());$this->claim($id,'preparing','staging',['activation'=>$attempt]);return ['state'=>'staging','envelope'=>$e];}return ['state'=>$p->state];}
        if($phase==='activate'&&$r->state==='staging'&&is_string($attestation)){[$s]=$this->checked($r);$a=LiveCutoverPolicy::attestation($attestation,(string)config('nodeaevor.stage17.offline_key'),time());if($a['server_uuid']!==$s->uuid||$a['attempt']!==$r->activation||$a['preparation']!==$r->preparation||$a['plan_digest']!==$r->plan_digest)throw new \RuntimeException('Automatic attestation binding changed.');$this->claim($id,'staging','activation_dispatch');$c=$this->cutovers->start($attestation);$this->claim($id,'activation_dispatch','activating');return ['state'=>$c->state];}
        if($phase==='status'&&$r->state==='activating'){$c=$this->cutovers->refresh($r->activation);if($c->state==='finalization_pending'&&$c->daemon_phase==='healthy'&&$c->runtime_patch!==null){$this->checked($r);$this->claim($id,'activating','commit_dispatch');$c=$this->cutovers->commitRuntime($r->activation);$this->claim($id,'commit_dispatch',$c->state==='healthy'?'healthy':'review_required');}elseif(in_array($c->state,['healthy','rolled_back','aborted'],true))$this->claim($id,'activating',$c->state);return ['state'=>$c->state];}
        throw new \RuntimeException('Unexpected automatic phase; inspect durable receipts.');
    }
}
