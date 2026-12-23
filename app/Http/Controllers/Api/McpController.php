<?php

namespace Pterodactyl\Http\Controllers\Api;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\AcceptHeader;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Server;
use Pterodactyl\Repositories\Wings\{DaemonPowerRepository,DaemonServerRepository};
use Pterodactyl\Services\NodeAevor\Permissions\StaffCredentialStore;
use Pterodactyl\Services\NodeAevor\Stage18\{McpProtocol,McpApprovals};

final class McpController extends Controller
{
    /** No browser sessions, arbitrary server IDs, arbitrary HTTP targets or general API tokens. */
    public function __invoke(Request $request,StaffCredentialStore $store,DaemonServerRepository $daemon,DaemonPowerRepository $power):\Symfony\Component\HttpFoundation\Response {
        $headers=['Cache-Control'=>'no-store','Referrer-Policy'=>'no-referrer','X-Content-Type-Options'=>'nosniff'];
        if(!config('nodeaevor.stage18.mcp'))return response('',404,$headers);
        if(!$request->isSecure()&&!app()->environment('testing'))return response('',403,$headers);
        if(!McpProtocol::origin($request->header('Origin'),(string)config('app.url')))return response('',403,$headers);
        if($request->query())return response('',400,$headers);
        $secret=$request->bearerToken();$ip=$request->ip();
        try{$ctx=$store->mcpContext($secret,$ip);}catch(\Throwable){return response('',503,$headers);}
        if(!$ctx)return response('',401,$headers+['WWW-Authenticate'=>'Bearer realm="NodeAevor MCP"']);
        if (!$request->isMethod('POST')) {
            return response('', 405, $headers + ['Allow' => 'POST']);
        }
        $mediaType = strtolower(trim(explode(';', (string) $request->header('Content-Type'), 2)[0]));
        if ($mediaType !== 'application/json') {
            return response('', 415, $headers);
        }
        $accept = AcceptHeader::fromString(strtolower((string) $request->header('Accept', '*/*')));
        if (($accept->get('application/json')?->getQuality() ?? 0) <= 0) {
            return response('', 406, $headers);
        }
        [$status,$body]=McpProtocol::handle($request->getContent(),$request->header('MCP-Protocol-Version'),$ctx['caps'],
            function(string $tool,\stdClass $args)use($secret,$ip,$store,$daemon,$power){
                $fresh=$store->mcpContext($secret,$ip,function($ctx)use($tool,$args,$daemon){
                    abort_unless(in_array($tool,array_column(McpProtocol::tools($ctx['caps']),'name'),true),403);
                    McpApprovals::event($ctx,$tool,'authorized');
                    $target=$ctx['target'];$key=$ctx['key'];
                    return match($tool){
                        'server_inspect'=>['id'=>(int)$target->id,'name'=>$target->name,'node_id'=>(int)$target->node_id,'location_id'=>(int)$target->location_id],
                        'server_resources'=>$this->metrics($daemon,$target),
                        'request_power_approval'=>McpApprovals::request($ctx,$args->operation,$args->action),
                        'power_status'=>McpApprovals::status($key,$args->operation),
                        'execute_approved_power'=>['execute'=>McpApprovals::status($key,$args->operation),'server_id'=>(int)$target->id],
                    };
                });
                abort_unless(is_array($fresh),403);
                if($tool!=='execute_approved_power')return $fresh;
                // The durable receipt and fresh approval are checked again under ownership/server locks in power().
                $actual=$store->power($secret,$fresh['server_id'],$ip,$fresh['execute']['action'],$args->operation,$power,'mcp');
                return $actual+['meaning'=>$actual['state']==='accepted'?'Daemon accepted the request; check actual server state.':'Inspect the receipt; do not retry an uncertain effect.'];
            });
        if($body===null)return response('', $status,$headers);
        return response()->json($body,$status,$headers);
    }

    private function metrics(DaemonServerRepository $daemon,object $target):array {
        $model=Server::query()->lockForUpdate()->findOrFail($target->id);
        abort_unless($model->uuid===$target->uuid&&(int)$model->node_id===(int)$target->node_id&&(int)$model->owner_id===(int)$target->owner_id,409);
        $node=DB::table('nodes')->where('id',$model->node_id)->lockForUpdate()->first(['id','location_id','scheme']);
        abort_unless($node&&(int)$node->location_id===(int)$target->location_id&&$node->scheme==='https',409);
        $raw=$daemon->setServer($model)->mcpResources();$u=$raw['utilization']??[];
        $numeric=static fn($v)=>is_numeric($v)&&is_finite((float)$v)&&(float)$v>=0?0+$v:null;
        return ['server_id'=>(int)$model->id,'observed_at'=>time(),'state'=>in_array($raw['state']??null,['running','starting','stopping','offline','stopped'],true)?$raw['state']:null,
            'cpu_percent'=>$numeric($u['cpu_absolute']??null),'memory_bytes'=>$numeric($u['memory_bytes']??null),'disk_bytes'=>$numeric($u['disk_bytes']??null),
            'network_rx_bytes'=>$numeric($u['network']['rx_bytes']??null),'network_tx_bytes'=>$numeric($u['network']['tx_bytes']??null),'uptime_ms'=>$numeric($u['uptime']??null)];
    }
}
