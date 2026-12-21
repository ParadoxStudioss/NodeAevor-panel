<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage08;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Models\Backup;
use Pterodactyl\Models\Schedule;
use Pterodactyl\Services\Backups\InitiateBackupService;
use Pterodactyl\Repositories\Wings\DaemonPowerRepository;
use Pterodactyl\Repositories\Wings\DaemonCommandRepository;
use Pterodactyl\Repositories\Wings\DaemonServerRepository;
use Pterodactyl\Jobs\Schedule\ExecuteWorkflowEffect;
use Pterodactyl\Exceptions\DisplayException;

/** Durable bounded parallel runtime. Reserve every target before admission and each effect before dispatch. */
final class WorkflowExecutor
{
    private const TABLE='nodeaevor_workflow_runs';
    public const RESERVATIONS='nodeaevor_workflow_reservations';
    public const EVENTS='nodeaevor_workflow_events';
    private const BLOCKING=['active','unknown_reconcile','cancelled_reconcile'];
    private const MAX_PARALLEL=4;

    public function __construct(private DaemonCommandRepository $commands,private DaemonPowerRepository $power,private DaemonServerRepository $servers,private InitiateBackupService $backups){}

    private function registry():array{return (array)config('nodeaevor.stage08.workflow_actions',[]);}
    private function cross():array{return (array)config('nodeaevor.stage08.workflow_cross_server_grants',[]);}

    public function authorize(Server $origin,User $actor,WorkflowDefinition $definition):array
    {
        return WorkflowDispatchPolicy::authorizeDefinition($definition,$origin->uuid,function($uuid,$permission)use($actor,$origin){
            $target=$uuid===$origin->uuid?$origin:Server::query()->where('uuid',$uuid)->first();
            return $target&&$actor->can($permission,$target);
        },$this->cross(),$this->registry());
    }

    public function start(Server $server,User $actor,WorkflowDefinition $definition):string
    {
        $ids=$this->authorize($server,$actor,$definition);
        return DB::transaction(function()use($server,$actor,$definition,$ids){
            $targets=Server::query()->whereIn('uuid',$ids)->orderBy('id')->lockForUpdate()->get()->keyBy('uuid');
            if(count($targets)!==count($ids)){throw new \InvalidArgumentException('Workflow target unavailable.');}
            $origin=$targets[$server->uuid];$actor=User::query()->findOrFail($actor->id);
            abort_unless($actor->can('schedule.update',$origin),403);
            WorkflowDispatchPolicy::authorizeDefinition($definition,$origin->uuid,fn($uuid,$permission)=>isset($targets[$uuid])&&$actor->can($permission,$targets[$uuid]),$this->cross(),$this->registry());
            foreach($targets as $target){
                if($target->status!==null||Schedule::query()->where('server_id',$target->id)->where('is_processing',true)->exists()||DB::table(self::RESERVATIONS)->where('server_id',$target->id)->exists()||DB::table(self::TABLE)->where('server_id',$target->id)->whereIn('state',self::BLOCKING)->exists()){
                    throw new DisplayException('A workflow target has an active or unresolved operation.');
                }
            }
            if(DB::table(self::TABLE)->where('server_id',$origin->id)->count()>=1000){throw new DisplayException('Workflow history quota reached; ask an operator to review retention.');}
            $id=bin2hex(random_bytes(16));$run=WorkflowRun::start($definition,$id,time());
            DB::table(self::TABLE)->insert(['id'=>$id,'server_id'=>$origin->id,'actor_id'=>$actor->id,'definition'=>$this->encode($definition->exportPrivate()),'journal'=>$this->encode($run->journal()),'state'=>'active','created_at'=>now(),'updated_at'=>now()]);
            foreach($targets as $target){DB::table(self::RESERVATIONS)->insert(['server_id'=>$target->id,'run_id'=>$id]);}
            return $id;
        });
    }
    public function status(Server $server,string $id):array
    {
        $row=DB::table(self::TABLE)->where('server_id',$server->id)->where('id',$id)->first();abort_if(!$row,404);
        return ['id'=>$id,'created_at'=>$row->created_at,'state'=>$row->state]+$this->load($row)->status();
    }
    public function cancel(Server $server,string $id):void
    {
        DB::transaction(function()use($server,$id){$row=DB::table(self::TABLE)->where('server_id',$server->id)->where('id',$id)->lockForUpdate()->first();abort_if(!$row,404);if($row->state!=='active'){return;}$run=$this->load($row);$run->cancel(time());$this->save($row,$run,$this->pending($row));});
    }

    /** Claim distinct target lanes in one transaction. Duplicate reserved jobs cannot send twice. */
    public function advance(string $id):void
    {
        $jobs=DB::transaction(function()use($id){
            $row=DB::table(self::TABLE)->where('id',$id)->lockForUpdate()->first();if(!$row||$row->state!=='active'){return [];}
            $run=$this->load($row);$pending=$this->pending($row);$run->tick(time());
            if($run->status()['state']!=='active'){$this->save($row,$run,$pending);return [];}
            $origin=Server::query()->findOrFail($row->server_id)->uuid;
            $definition=WorkflowDefinition::fromArray($this->decode($row->definition));$nodes=array_column($definition->exportPrivate()['nodes'],null,'id');
            $lanes=[];$jobs=[];$states=$run->status()['nodes'];
            foreach($states as $node=>$s){
                if($s['state']!=='claimed'){continue;}
                $lanes[WorkflowDispatchPolicy::lane($nodes[$node],$origin)]=true;
                $entry=$pending[$node]??null;
                if($entry&&in_array($entry['phase'],['reserved','observe'],true)){$jobs[]=[$node,$entry['claim']['token']];}
            }
            foreach(WorkflowDispatchPolicy::readyLanes($states,$nodes,$origin,self::MAX_PARALLEL) as $node){
                $claim=$run->claim($node,time());$pending[$node]=['claim'=>$claim,'phase'=>'reserved','remote'=>null];$jobs[]=[$node,$claim['token']];
            }
            $this->save($row,$run,$pending);return $jobs;
        });
        foreach($jobs as [$node,$token]){try{dispatch(new ExecuteWorkflowEffect($id,$node,$token));}catch(\Throwable){/* Reserved jobs can be safely recovered. */}}
    }

    public function execute(string $id,string $nodeId,string $token):void
    {
        $work=DB::transaction(function()use($id,$nodeId,$token){
            $row=DB::table(self::TABLE)->where('id',$id)->lockForUpdate()->first();if(!$row||$row->state!=='active'){return null;}
            $run=$this->load($row);$pending=$this->pending($row);$entry=$pending[$nodeId]??null;
            if(!$entry||!hash_equals($entry['claim']['token'],$token)||($run->status()['nodes'][$nodeId]['state']??null)!=='claimed'||time()>=$entry['claim']['deadline']){return null;}
            if($entry['phase']==='reserved'){$pending[$nodeId]['phase']='executing';$this->save($row,$run,$pending);}
            elseif($entry['phase']!=='observe'){return null;} // A duplicate cannot re-send a claimed effect.
            return [$row,$entry];
        });
        if(!$work){return;}[$row,$entry]=$work;$claim=$entry['claim'];$node=$claim['node'];$remote=$entry['remote'];$result='unknown';$next=null;
        if(!$this->claimCurrent($id,$nodeId,$token)){return;}
        try{
            $origin=Server::query()->find($row->server_id);$actor=User::query()->find($row->actor_id);
            $server=$origin?Server::query()->where('uuid',WorkflowDispatchPolicy::lane($node,$origin->uuid))->first():null;
            $permission=WorkflowDispatchPolicy::permission($node)??(WorkflowDispatchPolicy::registered($node)?'workflow.registered':null);
            $authorized=$server&&$origin&&$actor&&$permission&&$actor->can('schedule.update',$origin)&&$actor->can('schedule.update',$server)&&$actor->can($permission,$server)&&DB::table(self::RESERVATIONS)->where('server_id',$server->id)->where('run_id',$id)->exists();
            if($authorized&&$origin->id!==$server->id){$authorized=in_array($server->uuid,$this->cross()[$origin->uuid]??[],true)&&$actor->can('workflow.cross-server',$origin)&&$actor->can('workflow.cross-server',$server);}
            if($authorized&&$node['kind']==='update_request'){$authorized=$actor->can('backup.create',$server)&&$actor->can('backup.delete',$server);}
            if(!$authorized){$result=WorkflowDispatchPolicy::authorizationOutcome(false,$remote!==null);}
            elseif($server->status!==null||Schedule::query()->where('server_id',$server->id)->where('is_processing',true)->exists()){$result=$remote?'unknown':'no_effect';}
            elseif($remote){
                if(in_array($node['kind'],['backup','update_request'],true)){$backup=Backup::query()->where('server_id',$server->id)->whereKey($remote['backup'])->first();$result=WorkflowDispatchPolicy::backupOutcome($backup?['completed_at'=>$backup->completed_at,'successful'=>$backup->is_successful,'checksum'=>$backup->checksum]:null);
                    if($node['kind']==='update_request'&&$result==='success'){if(!$backup->is_locked||!empty($backup->ignored_files)||!$this->claimCurrent($id,$nodeId,$token)){$result='unknown';}else{$result=$this->publishUpdate($server,$actor,$id,$nodeId,$token,$node);}}}
                elseif($node['kind']==='power'){$state=$this->servers->setServer($server)->getDetails()['state']??null;$result=$state===$remote['target']?'success':null;}
                if($result===null){$next=$remote;}
            }else{
                $server->validateCurrentState();if(!$this->claimCurrent($id,$nodeId,$token)){return;}$c=$node['config'];
                switch($node['kind']){
                    case 'condition':$result=WorkflowDispatchPolicy::condition($c,$this->servers->setServer($server)->getDetails()['state']??null);break;
                    case 'command':$this->commands->setServer($server)->send($c['command']);$result='success';break;
                    case 'power':$this->power->setServer($server)->send($c['signal']);if($c['signal']==='restart'){$result='success';}else{$result=null;$next=['target'=>$c['signal']==='start'?'running':'offline'];}break;
                    case 'backup':$backup=$this->backups->handle($server,$c['label']??null,false);$result=null;$next=['backup'=>$backup->id];break;
                    case 'http':$result=RegisteredWorkflowActions::send(RegisteredWorkflowActions::lookup($this->registry(),$server->uuid,$node),max(1,$claim['deadline']-time()));break;
                    case 'update_request':
                        // Every update request first obtains an observed, recent locked backup; no actual game update is performed here.
                        $backupId=DB::transaction(function()use($server,$actor,$node,$id,$nodeId,$token){
                            $server=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
                            abort_unless($actor->can('workflow.registered',$server)&&$actor->can('backup.create',$server)&&$actor->can('backup.delete',$server)&&$this->claimCurrent($id,$nodeId,$token),403);
                            RegisteredWorkflowActions::lookup($this->registry(),$server->uuid,$node);
                            try{app(ReinstallBackupGuard::class)->assertFresh($server,'Workflow update');return null;}catch(DisplayException){}
                            if($server->backups()->whereNull('completed_at')->exists()){throw new DisplayException('A backup is already in progress.');}
                            return $this->backups->setIsLocked(true)->setIgnoredFiles([])->handle($server,'NodeAevor workflow pre-update',false)->id;
                        });
                        if($backupId!==null){$result=null;$next=['backup'=>$backupId];}
                        else{$result=$this->publishUpdate($server,$actor,$id,$nodeId,$token,$node);}
                        break;
                    case 'notification':case 'maintenance':
                        $template=RegisteredWorkflowActions::lookup($this->registry(),$server->uuid,$node);
                        // Durable in-panel notification or request handoff, not proof of an external maintenance/update.
                        DB::transaction(function()use($id,$nodeId,$token,$server,$actor,$node,$template){$locked=DB::table(self::TABLE)->where('id',$id)->lockForUpdate()->first();abort_unless($locked&&$this->claimCurrent($id,$nodeId,$token)&&$actor->can('workflow.registered',$server),409);DB::table(self::EVENTS)->insertOrIgnore(['run_id'=>$id,'server_id'=>$server->id,'node'=>$nodeId,'kind'=>$node['kind'],'message'=>$template['message'],'created_at'=>now()]);});$result='success';break;
                    default:$result='denied';
                }
            }
        }catch(\Throwable){$result='unknown';$next=null;}
        DB::transaction(function()use($id,$nodeId,$token,$result,$next){
            $row=DB::table(self::TABLE)->where('id',$id)->lockForUpdate()->first();if(!$row||$row->state!=='active'){return;}$run=$this->load($row);$pending=$this->pending($row);$entry=$pending[$nodeId]??null;
            if(!$entry||!hash_equals($entry['claim']['token'],$token)||($run->status()['nodes'][$nodeId]['state']??null)!=='claimed'){return;}
            if($result===null&&$next!==null&&time()<$entry['claim']['deadline']){$pending[$nodeId]['phase']='observe';$pending[$nodeId]['remote']=$next;$this->save($row,$run,$pending);return;}
            $run->finish($nodeId,$token,$result??'unknown',time());unset($pending[$nodeId]);$this->save($row,$run,$pending);
        });
    }

    private function publishUpdate(Server $server,User $actor,string $id,string $nodeId,string $token,array $node):string
    {
        return DB::transaction(function()use($server,$actor,$id,$nodeId,$token,$node){
            $server=Server::query()->whereKey($server->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->can('workflow.registered',$server)&&$actor->can('schedule.update',$server)&&$actor->can('backup.create',$server)&&$actor->can('backup.delete',$server),403);
            $locked=DB::table(self::TABLE)->where('id',$id)->lockForUpdate()->first();
            abort_unless($locked&&$this->claimCurrent($id,$nodeId,$token),409);
            app(ReinstallBackupGuard::class)->assertFresh($server,'Workflow update');
            $template=RegisteredWorkflowActions::lookup($this->registry(),$server->uuid,$node);
            \Pterodactyl\Services\NodeAevor\Stage17\AutomaticUpdates::queue($server,$actor,$node['config']['policy']);
            DB::table(self::EVENTS)->insertOrIgnore(['run_id'=>$id,'server_id'=>$server->id,'node'=>$nodeId,'kind'=>'update_request','message'=>$template['message'],'created_at'=>now()]);return 'success';
        });
    }
    private function claimCurrent(string $id,string $node,string $token):bool
    {
        $row=DB::table(self::TABLE)->where('id',$id)->where('state','active')->first();if(!$row){return false;}$entry=$this->pending($row)[$node]??null;
        return $entry&&time()<$entry['claim']['deadline']&&hash_equals($entry['claim']['token'],$token)&&($this->load($row)->status()['nodes'][$node]['state']??null)==='claimed';
    }
    public function needsTick(string $id):bool{return DB::table(self::TABLE)->where('id',$id)->where('state','active')->exists();}
    private function load(object $row):WorkflowRun{return WorkflowRun::restore(WorkflowDefinition::fromArray($this->decode($row->definition)),$this->decode($row->journal));}
    private function pending(object $row):array{return $row->pending?$this->decode($row->pending):[];}
    private function encode(array $value):string{return Crypt::encryptString(json_encode($value,JSON_THROW_ON_ERROR));}
    private function decode(string $value):array{return json_decode(Crypt::decryptString($value),true,32,JSON_THROW_ON_ERROR);}
    private function save(object $row,WorkflowRun $run,array $pending):void
    {
        $state=$run->status()['state'];DB::table(self::TABLE)->where('id',$row->id)->update(['journal'=>$this->encode($run->journal()),'state'=>$state,'pending'=>$pending?$this->encode($pending):null,'updated_at'=>now()]);
        if(!in_array($state,self::BLOCKING,true)){DB::table(self::RESERVATIONS)->where('run_id',$row->id)->delete();}
    }
}
