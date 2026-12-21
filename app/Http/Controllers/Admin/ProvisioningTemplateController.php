<?php
namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\AdminDocumentStore;
use Pterodactyl\Services\NodeAevor\Stage09\ReviewedTemplate;
use Pterodactyl\Services\NodeAevor\Stage09\TemplateManifest;
use Pterodactyl\Services\Servers\ServerCreationService;

final class ProvisioningTemplateController extends Controller
{
    public function __construct(private AdminDocumentStore $store,private RoleStore $roles,private SessionRegistry $sessions) {}
    private function actor(Request $request): \Pterodactyl\Models\User
    {
        abort_unless(config('nodeaevor.stage09.templates_enabled'),404);
        $actor=$request->user();abort_unless($actor&&$actor->use_totp&&$this->sessions->current($request,$actor),403);$this->roles->assertOwner($actor->id);return $actor;
    }
    public function index(Request $request): \Illuminate\View\View
    {
        $this->actor($request);
        $input=$request->validate(['source_server'=>'nullable|integer|min:1','egg'=>'nullable|integer|min:1']);
        $draft=null;
        try {
            if(isset($input['source_server'])) $draft=ReviewedTemplate::fromServer(Server::query()->findOrFail($input['source_server']));
            elseif(isset($input['egg'])) {
                $egg=Egg::query()->findOrFail($input['egg']);
                $draft=['version'=>1,'name'=>$egg->name,'egg_id'=>$egg->id,'egg_digest'=>ReviewedTemplate::digest($egg),'image'=>array_values($egg->docker_images??[])[0]??'', 'memory'=>1024,'disk'=>4096,'cpu'=>100,'swap'=>0,'io'=>500,'database_limit'=>0,'allocation_limit'=>1,'backup_limit'=>1];
            }
        } catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['source_server'=>$e->getMessage()]);}
        return view('admin.nodeaevor.templates',['document'=>$this->store->read('templates'),'draft'=>$draft]);
    }
    public function change(Request $request,ServerCreationService $creation): \Illuminate\Http\RedirectResponse
    {
        $actor=$this->actor($request);
        $data=$request->validate(['operation'=>'required|in:save,remove,provision','revision'=>'required|integer|min:0','template_id'=>'nullable|regex:/\A[a-f0-9]{32}\z/','manifest'=>'nullable|string|max:16384','current_password'=>'required|string|max:4096','reviewed'=>'accepted_if:operation,save,provision','owner_id'=>'required_if:operation,provision|nullable|integer|exists:users,id','node_id'=>'required_if:operation,provision|nullable|integer|exists:nodes,id','allocation_id'=>'required_if:operation,provision|nullable|integer|exists:allocations,id','server_name'=>'required_if:operation,provision|nullable|string|max:191']);
        $this->sessions->stepUp($request,$actor,$data['current_password'],true);
        try {
            $op=$data['operation'];$id=$data['template_id']??null;
            if($op==='save') {
                $template=TemplateManifest::normalize(json_decode($data['manifest']??'',true,64,JSON_THROW_ON_ERROR));
                ReviewedTemplate::verify($template);$id??=bin2hex(random_bytes(16));
                $this->store->publish('templates',$actor->id,(int)$data['revision'],'save',function($state)use($id,$template){$state['items'][$id]=$template;if(count($state['items'])>32)throw new \InvalidArgumentException('Template catalog limit reached.');return $state;});
            } elseif($op==='remove') {
                $this->store->publish('templates',$actor->id,(int)$data['revision'],'remove',function($state)use($id){if(!$id||!isset($state['items'][$id]))throw new \InvalidArgumentException('Template not found.');unset($state['items'][$id]);return $state;});
            } else {
                $doc=$this->store->read('templates');abort_unless($doc['revision']===(int)$data['revision'],409,'Template catalog changed; reload.');
                if(!$id||!isset($doc['payload']['items'][$id]))throw new \InvalidArgumentException('Template not found.');
                $template=TemplateManifest::normalize($doc['payload']['items'][$id]);$egg=ReviewedTemplate::verify($template);
                $environment=$egg->variables()->get(['env_variable','default_value'])->pluck('default_value','env_variable')->all();
                $params=array_intersect_key($template,TemplateManifest::LIMITS);
                $params+=['name'=>$data['server_name'],'owner_id'=>(int)$data['owner_id'],'node_id'=>(int)$data['node_id'],'allocation_id'=>(int)$data['allocation_id'],'nest_id'=>$egg->nest_id,'egg_id'=>$egg->id,'image'=>$template['image'],'startup'=>$egg->startup,'environment'=>$environment,'start_on_completion'=>false,'skip_scripts'=>false];
                $server=$creation->handle($params);
                return redirect()->route('admin.servers.view',$server->id);
            }
        }catch(\InvalidArgumentException|\JsonException $e){throw ValidationException::withMessages(['manifest'=>$e instanceof \JsonException?'Invalid manifest JSON.':$e->getMessage()]);}
        return redirect()->route('admin.nodeaevor.templates')->with('status','Template catalog updated.');
    }
}
