<?php
namespace Pterodactyl\Http\Controllers\Api\Client\Servers;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowDefinition;
use Pterodactyl\Services\NodeAevor\Stage08\WorkflowExecutor;
use Pterodactyl\Jobs\Schedule\TickWorkflowRun;
final class WorkflowRunController {
    private function guard(Request $request,Server $server,string $permission):void {
        abort_unless(config('nodeaevor.stage08.workflow_runtime',false),404);
        abort_unless($request->user()->can($permission,$server)&&\Pterodactyl\Services\NodeAevor\Stage08\ResourceScope::forActor($request->user(),$server)===[],403);
    }
    public function start(Request $request,Server $server,WorkflowExecutor $executor):JsonResponse {
        $this->guard($request,$server,'schedule.update');
        try{$definition=WorkflowDefinition::fromJson($request->getContent());$id=$executor->start($server,$request->user(),$definition);}catch(\InvalidArgumentException $e){abort(422,$e->getMessage());}
        // Durable row already exists. The scheduler can recover if initial enqueue fails.
        try{dispatch(new TickWorkflowRun($id));}catch(\Throwable){}
        return new JsonResponse(['id'=>$id],202,['Cache-Control'=>'private,no-store']);
    }
    public function show(Request $request,Server $server,string $run,WorkflowExecutor $executor):JsonResponse {
        $this->guard($request,$server,'schedule.read');
        return new JsonResponse($executor->status($server,$run),200,['Cache-Control'=>'private,no-store']);
    }
    public function cancel(Request $request,Server $server,string $run,WorkflowExecutor $executor):JsonResponse {
        $this->guard($request,$server,'schedule.update');$executor->cancel($server,$run);
        return new JsonResponse([],202,['Cache-Control'=>'private,no-store']);
    }
    public function events(Request $request,Server $server):JsonResponse {
        $this->guard($request,$server,'schedule.read');
        return new JsonResponse(['data'=>\Illuminate\Support\Facades\DB::table(WorkflowExecutor::EVENTS)->where('server_id',$server->id)->orderByDesc('id')->limit(100)->get(['id','run_id','node','kind','message','acknowledged_at','created_at'])],200,['Cache-Control'=>'private,no-store']);
    }
    public function acknowledge(Request $request,Server $server,int $event):JsonResponse {
        $this->guard($request,$server,'schedule.update');
        abort_unless($request->user()->root_admin||$request->user()->id===$server->owner_id,403);
        \Illuminate\Support\Facades\DB::table(WorkflowExecutor::EVENTS)->where('server_id',$server->id)->where('id',$event)->whereNull('acknowledged_at')->update(['acknowledged_at'=>now()]);
        return new JsonResponse([],204);
    }
    public function index(Request $request,Server $server):JsonResponse {
        $this->guard($request,$server,'schedule.read');
        return new JsonResponse(['data'=>\Illuminate\Support\Facades\DB::table('nodeaevor_workflow_runs')->where('server_id',$server->id)->orderByDesc('created_at')->limit(100)->get(['id','state','created_at','updated_at'])],200,['Cache-Control'=>'private,no-store']);
    }
}
