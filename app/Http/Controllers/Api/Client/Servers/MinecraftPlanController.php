<?php
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;
use Illuminate\Http\{Request,JsonResponse};
use Pterodactyl\Models\Server;
use Pterodactyl\Services\NodeAevor\Stage16\{VersionPlans,PublisherUnavailable,Metadata,PlanPolicy};
final class MinecraftPlanController {
    public function __construct(private VersionPlans $plans){}
    private function reply(callable $fn):JsonResponse{
        try{return new JsonResponse($fn(),200,['Cache-Control'=>'private,no-store']);}catch(PublisherUnavailable $e){return new JsonResponse(['message'=>'Publisher unavailable or rate limited. Try again later.'],503,['Cache-Control'=>'private,no-store','Retry-After'=>'60']);}catch(\InvalidArgumentException $e){return new JsonResponse(['message'=>$e->getMessage()],422,['Cache-Control'=>'private,no-store']);}
    }
    public function capability(Request $r,Server $server):JsonResponse{return $this->reply(fn()=>$this->plans->capability($r->user(),$server));}
    public function games(Request $r,Server $server):JsonResponse{return $this->reply(function()use($r,$server){$targets=VersionPlans::guard($r->user(),$server);$family=$r->validate(['family'=>'nullable|string|max:20'])['family']??array_key_first($targets);abort_unless(isset($targets[$family]),404);$m=$this->plans->metadata();return ['games'=>$m->games($family),'sources'=>$m->sources()];});}
    public function builds(Request $r,Server $server):JsonResponse{return $this->reply(function()use($r,$server){$v=$r->validate(['family'=>'required|string|max:20','game'=>'required|string|max:120']);$targets=VersionPlans::guard($r->user(),$server);abort_unless(isset($targets[$v['family']]),404);$m=$this->plans->metadata();return ['builds'=>$m->builds($v['family'],$v['game']),'sources'=>$m->sources()];});}
    public function versions(Request $r,Server $server):JsonResponse{return $this->reply(function()use($r,$server){$v=$r->validate(['provider'=>'required|in:modrinth,curseforge,hangar','project'=>'required|string|max:120','installed'=>'nullable|string|max:120']);VersionPlans::guard($r->user(),$server);$current=VersionPlans::current($server,VersionPlans::registry($server->egg));if(!$current['game']||in_array(strtolower($current['game']),['latest','recommended','stable'],true))throw new \InvalidArgumentException('Current game version must be pinned.');$m=$this->plans->content();return $m->versions($v['provider'],$v['project'],$current['family'],$current['game'],$v['installed']??null)+['sources'=>$m->sources()];});}
    public function store(Request $r,Server $server):JsonResponse{
        abort_if(strlen($r->getContent())>16000,413);$v=$r->validate(['action'=>'required|in:'.implode(',',PlanPolicy::ACTIONS),'family'=>'required|string|max:20','game'=>'required|string|max:120','build'=>'required|string|max:120','content'=>'nullable|array|max:8','content.*'=>'array:provider,project,version','content.*.provider'=>'required|string|in:modrinth,curseforge,hangar','content.*.project'=>'required|string|max:120','content.*.version'=>'required|string|max:120','path'=>'nullable|string|max:240','expected_sha256'=>'nullable|string|size:64','properties'=>'nullable|array|max:12','properties.*'=>'string|max:64']);
        return $this->reply(fn()=>$this->plans->build($r->user(),$server,$v));
    }
    public function show(Request $r,Server $server,string $plan):JsonResponse{return $this->reply(fn()=>$this->plans->show($r->user(),$server,$plan));}
    public function receipts(Request $r,Server $server,string $plan):JsonResponse{return $this->reply(function()use($r,$server,$plan){
        abort_unless(config('nodeaevor.stage17.offline_export')||config('nodeaevor.stage17.prepare')||config('nodeaevor.stage17.live'),404);
        $this->plans->show($r->user(),$server,$plan);
        $rows=\Illuminate\Support\Facades\DB::table('nodeaevor_minecraft_receipts')->where('server_id',$server->id)->where('plan_id',$plan)->orderByDesc('observed')->limit(20)->get(['nonce','phase','observed','snapshot_sha256','candidate_sha256','health']);
        $preparations=config('nodeaevor.stage17.prepare')?\Illuminate\Support\Facades\DB::table('nodeaevor_minecraft_preparations')->where('server_id',$server->id)->where('plan_id',$plan)->orderByDesc('created_at')->limit(20)->get(['attempt','state','archive_sha256','inventory_sha256','archive_bytes','observed_at']):[];
        $cutovers=config('nodeaevor.stage17.live')?\Illuminate\Support\Facades\DB::table('nodeaevor_minecraft_cutovers')->where('server_id',$server->id)->where('actor_id',$r->user()->id)->where('plan_id',$plan)->orderByDesc('created_at')->limit(20)->get(['attempt','state','daemon_phase','before','after','observed_at']):[];
        return ['receipts'=>$rows,'preparations'=>$preparations,'cutovers'=>$cutovers,'live_dispatch'=>false,'health'=>'unverified'];
    });}
    public function approve(Request $r,Server $server,string $plan):JsonResponse{$v=$r->validate(['digest'=>'required|string|regex:/^[a-f0-9]{64}$/D','eula'=>'accepted','risks'=>'accepted','backup'=>'accepted']);return $this->reply(fn()=>$this->plans->approve($r->user(),$server,$plan,$v['digest']));}
}
