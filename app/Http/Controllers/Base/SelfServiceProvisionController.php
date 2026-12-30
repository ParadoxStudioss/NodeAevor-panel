<?php
namespace Pterodactyl\Http\Controllers\Base;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\{AdminDocumentStore,SelfServicePolicy,UserQuota,ReviewedTemplate,TemplateManifest,LifecycleHistory,QuotaPolicy};
use Pterodactyl\Services\Servers\ServerCreationService;

final class SelfServiceProvisionController extends Controller
{
    private function actor(Request $request,SessionRegistry $sessions): User
    {
        abort_unless(config('nodeaevor.stage09.self_service')&&config('nodeaevor.stage09.templates_enabled')&&UserQuota::enabled()&&LifecycleHistory::enabled(),404);
        $actor=$request->user();abort_unless($actor&&$actor->use_totp&&$sessions->current($request,$actor),403);return $actor;
    }
    private function offers(User $actor,AdminDocumentStore $store): array
    {
        $templates=$store->read('templates')['payload']['items']??[];$result=[];
        foreach((array)config('nodeaevor.stage09.self_service_offers',[]) as $id=>$raw){
            if(!is_string($id)||!preg_match('/\A[a-z0-9-]{1,64}\z/',$id))continue;
            try{$result[$id]=SelfServicePolicy::offer($raw,$actor->id,$templates,UserQuota::limits($actor->id));}catch(\InvalidArgumentException){continue;}
        }
        return $result;
    }
    public function index(Request $request,SessionRegistry $sessions,AdminDocumentStore $store): \Illuminate\Http\Response
    {
        $actor = $this->actor($request, $sessions);
        $token = (string) Str::uuid();
        $request->session()->put('nodeaevor.provision_token', $token);
        $offers = $this->offers($actor, $store);
        $requests = DB::table('nodeaevor_provision_requests')->where('user_id', $actor->id);
        $history = (clone $requests)->orderByDesc('created_at')->limit(20)->get();
        $owned = Server::query()->where('owner_id', $actor->id);
        $servers = (clone $owned)->whereIn('id', $history->pluck('server_id')->filter())
            ->get(['id', 'owner_id', 'external_id', 'status'])->keyBy('id');
        foreach ($history as $row) {
            $row->panel_state = SelfServicePolicy::panelState($row, $servers->get($row->server_id));
        }

        // Read-only availability hints. The POST must independently verify scope, capacity and reservation.
        if ($offers) {
            $pending = $requests->whereIn('state', ['reserved', 'uncertain'])->exists();
            $limits = UserQuota::limits($actor->id);
            $usage = $owned->get(['memory', 'disk', 'cpu'])->map(fn ($server) => [
                'memory' => (int) $server->memory, 'disk' => (int) $server->disk, 'cpu' => (int) $server->cpu,
            ]);
            $pool = collect($offers)->pluck('allocation_ids')->flatten()->unique();
            $free = Allocation::query()->whereIntegerInRaw('id', $pool)->whereNull('server_id')->pluck('node_id', 'id');
            foreach ($offers as $id => $offer) {
                $available = collect($offer['allocation_ids'])->contains(fn ($port) => (int) $free->get($port) === $offer['node_id']);
                try {
                    QuotaPolicy::check($limits, $usage, $offer['template']);
                    $reason = $available ? null : 'No port is currently available for this configuration.';
                } catch (\InvalidArgumentException) {
                    $reason = 'This configuration exceeds your remaining account quota.';
                }
                $offers[$id]['unavailable'] = $pending ? 'A previous request needs host review before you can submit another.' : $reason;
            }
        }

        return response()->view('nodeaevor.self-service', compact('offers', 'history', 'token'))->header('Cache-Control', 'no-store');
    }
    public function store(Request $request,SessionRegistry $sessions,AdminDocumentStore $store,ServerCreationService $creation): \Illuminate\Http\RedirectResponse
    {
        $actor=$this->actor($request,$sessions);
        $input=$request->validate(['request_id'=>'required|uuid','offer'=>'required|string|max:64','name'=>'required|string|min:1|max:191','reviewed'=>'accepted','current_password'=>'required|string|max:4096']);
        $sessions->stepUp($request,$actor,$input['current_password'],true);
        $token=$request->session()->get('nodeaevor.provision_token');abort_unless(is_string($token)&&hash_equals($token,$input['request_id']),409,'Reload the provisioning page.');
        $request->session()->forget('nodeaevor.provision_token');
        $offer=$this->offers($actor,$store)[$input['offer']]??null;abort_unless($offer,403,'Offer unavailable.');
        $template=$offer['template'];$egg=ReviewedTemplate::verify($template);
        $allocation=Allocation::query()->where('node_id',$offer['node_id'])->whereIn('id',$offer['allocation_ids'])->whereNull('server_id')->orderBy('id')->first();
        abort_unless($allocation,409,'No approved allocation is free.');
        // Claim the request durably before invoking the remote effect. No automatic replay after a crash.
        DB::transaction(function()use($actor,$input,$template){
            UserQuota::lock([$actor->id]);
            UserQuota::check($actor->id,$template);
            abort_if(DB::table('nodeaevor_provision_requests')->where('user_id',$actor->id)->whereIn('state',['reserved','uncertain'])->exists(),409,'An existing request requires operator reconciliation.');
            DB::table('nodeaevor_provision_requests')->insert(['id'=>$input['request_id'],'user_id'=>$actor->id,'offer'=>$input['offer'],'state'=>'reserved','created_at'=>now(),'updated_at'=>now()]);
        });
        try{
            $environment=$egg->variables()->get(['env_variable','default_value'])->pluck('default_value','env_variable')->all();
            $params=array_intersect_key($template,TemplateManifest::LIMITS);
            $params+=['name'=>$input['name'],'owner_id'=>$actor->id,'node_id'=>$offer['node_id'],'allocation_id'=>$allocation->id,'nest_id'=>$egg->nest_id,'egg_id'=>$egg->id,'image'=>$template['image'],'startup'=>$egg->startup,'environment'=>$environment,'start_on_completion'=>false,'skip_scripts'=>false,'external_id'=>'na-provision-'.$input['request_id']];
            $server=$creation->handle($params);
            DB::table('nodeaevor_provision_requests')->where('id',$input['request_id'])->update(['state'=>'acknowledged','server_id'=>$server->id,'updated_at'=>now()]);
        }catch(\Throwable){
            // Some exceptions can occur after allocation or daemon dispatch. Do not retry or disclose internals.
            DB::table('nodeaevor_provision_requests')->where('id',$input['request_id'])->update(['state'=>'uncertain','updated_at'=>now()]);
            return redirect()->route('nodeaevor.self-service')->with('status','Request requires operator reconciliation. No automatic retry.');
        }
        return redirect()->route('nodeaevor.self-service')->with('status','Provisioning request acknowledged. Installation may still be pending.');
    }
}
