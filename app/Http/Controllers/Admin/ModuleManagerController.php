<?php
namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\AdminDocumentStore;
use Pterodactyl\Services\NodeAevor\Stage09\ModuleRegistry;

final class ModuleManagerController extends Controller
{
    private function actor(Request $request, RoleStore $roles, SessionRegistry $sessions): \Pterodactyl\Models\User
    {
        abort_unless(config('nodeaevor.stage09.module_manager'),404);
        $actor=$request->user();abort_unless($actor&&$actor->use_totp&&$sessions->current($request,$actor),403);$roles->assertOwner($actor->id);return $actor;
    }
    public function index(Request $request,RoleStore $roles,SessionRegistry $sessions,AdminDocumentStore $store): \Illuminate\View\View
    {
        $this->actor($request,$roles,$sessions);
        return view('admin.nodeaevor.modules',['document'=>$store->read('modules'),'catalog'=>ModuleRegistry::catalog(),'safeMode'=>(bool)config('nodeaevor.stage09.module_safe_mode'),'history'=>$store->history('modules'),'signedCatalog'=>$store->read('module_catalog'),'catalogKeyConfigured'=>strlen((string)config('nodeaevor.stage09.catalog_public_key'))>0]);
    }
    public function importCatalog(Request $request, RoleStore $roles, SessionRegistry $sessions, AdminDocumentStore $store): \Illuminate\Http\RedirectResponse
    {
        $actor=$this->actor($request,$roles,$sessions);
        $input=$request->validate(['revision'=>'required|integer|min:0','catalog'=>'required|file|max:32','signature'=>'required|string|max:128','current_password'=>'required|string|max:4096']);
        $sessions->stepUp($request,$actor,$input['current_password'],true);
        try {
            $bytes=file_get_contents($request->file('catalog')->getRealPath());
            if($bytes===false)throw new \InvalidArgumentException('Cannot read catalog.');
            $summary=\Pterodactyl\Services\NodeAevor\Stage09\SignedModuleCatalog::inspect($bytes,trim($input['signature']),(string)config('nodeaevor.stage09.catalog_public_key'));
            $store->publish('module_catalog',$actor->id,(int)$input['revision'],'publish',fn()=> $summary);
        }catch(\InvalidArgumentException|\JsonException $e){throw ValidationException::withMessages(['catalog'=>'Catalog rejected: '.$e->getMessage()]);}
        return redirect()->route('admin.nodeaevor.modules')->with('status','Signed metadata catalog saved. No module installed or activated.');
    }
    public function change(Request $request,RoleStore $roles,SessionRegistry $sessions,AdminDocumentStore $store): \Illuminate\Http\RedirectResponse
    {
        $actor=$this->actor($request,$roles,$sessions);
        $input=$request->validate(['revision'=>'required|integer|min:0','module'=>'required|string|max:80','operation'=>'required|in:enable,disable,install,update,configure,rollback','settings'=>'nullable|string|max:4096','rollback_revision'=>'nullable|integer|min:1','current_password'=>'required|string|max:4096']);
        $sessions->stepUp($request,$actor,$input['current_password'],true);
        try {
            $op=$input['operation'];$class=\Pterodactyl\Services\NodeAevor\Stage09\ModuleLifecycle::class;
            $catalog=$store->read('module_catalog')['payload'];
            $key=base64_decode((string)config('nodeaevor.stage09.catalog_public_key'),true);
            if($key===false||strlen($key)!==32||!hash_equals($catalog['key_fingerprint']??'',hash('sha256',$key)))$catalog=[];
            $settings=$op==='configure'?json_decode($input['settings']??'',true,16,JSON_THROW_ON_ERROR):null;
            if($op==='configure'&&!is_array($settings))throw new \InvalidArgumentException('Settings must be a JSON object.');
            $historic=$op==='rollback'?$store->historical('modules',(int)($input['rollback_revision']??0)):null;
            $store->publish('modules',$actor->id,(int)$input['revision'],$op,fn($state)=>$op==='rollback'?$class::rollback($historic):$class::transition($state,$input['module'],$op,$settings,$catalog));
        }
        catch(\InvalidArgumentException|\JsonException $e){throw ValidationException::withMessages(['module'=>$e->getMessage()]);}
        return redirect()->route('admin.nodeaevor.modules')->with('status','Module configuration saved. No remote code installed.');
    }
}
