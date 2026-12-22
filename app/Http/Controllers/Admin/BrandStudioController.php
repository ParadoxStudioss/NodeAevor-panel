<?php
namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\AdminDocumentStore;
use Pterodactyl\Services\NodeAevor\Stage09\BrandDocument;
use Pterodactyl\Support\Branding\Brand;

final class BrandStudioController extends Controller
{
    public function __construct(private AdminDocumentStore $store, private RoleStore $roles, private SessionRegistry $sessions) {}
    private function authorizeOwner(Request $request): void
    {
        abort_unless(config('nodeaevor.stage09.branding_studio'),404);
        $actor=$request->user();
        abort_unless($actor,403);
        $this->roles->assertOwner($actor->id);
        abort_unless($actor->use_totp,403,'Enable two-factor authentication on the designated Owner account.');
        abort_unless(config('nodeaevor.sessions.enabled'),403,'Branding requires tracked sessions. Enable NODEAEVOR_TRACKED_SESSIONS and sign in over HTTPS.');
        abort_unless($this->sessions->current($request,$actor),403,'The Owner needs an active browser session. Sign in with two-factor authentication over HTTPS.');
    }
    public function index(Request $request): \Illuminate\View\View
    {
        $this->authorizeOwner($request);
        $document=$this->store->read('brand');
        $payload=$document['revision'] ? $document['payload'] : (array)config('nodeaevor.brand.published',[]);
        return view('admin.nodeaevor.brand-studio',['document'=>$document,'draft'=>array_filter($payload,fn($v)=>$v!==null),'preview'=>Brand::current(),'history'=>$this->store->history('brand')]);
    }
    public function livePreview(Request $request): \Illuminate\Http\JsonResponse
    {
        $this->authorizeOwner($request);
        $input=$request->validate(['revision'=>'required|integer|min:0','document'=>'required|string|max:32768']);
        abort_unless($this->store->read('brand')['revision']===(int)$input['revision'],409,'Brand changed; reload before previewing.');
        try {
            $directory=public_path('nodeaevor/brand-assets');
            $draft=BrandDocument::normalize(json_decode($input['document'],true,64,JSON_THROW_ON_ERROR),$directory);
            return response()->json(Brand::resolve($draft,config('app.name'),$directory))->header('Cache-Control','no-store');
        } catch (\InvalidArgumentException|\JsonException $e) {
            throw ValidationException::withMessages(['document'=>$e instanceof \JsonException ? 'Invalid JSON document.' : $e->getMessage()]);
        }
    }
    public function change(Request $request): \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
    {
        $this->authorizeOwner($request);
        $input=$request->validate(['operation'=>'required|in:preview,publish,reset,rollback','revision'=>'required|integer|min:0','document'=>'nullable|string|max:32768','rollback_revision'=>'nullable|integer|min:1','current_password'=>'nullable|string|max:4096']);
        $actor=$request->user(); $op=$input['operation']; $directory=public_path('nodeaevor/brand-assets');
        try {
            if ($op==='reset') $draft=['version'=>1];
            elseif ($op==='rollback') $draft=$this->store->historical('brand',(int)($input['rollback_revision']??0));
            else $draft=json_decode($input['document']??'',true,64,JSON_THROW_ON_ERROR);
            $draft=BrandDocument::normalize($draft,$directory);
            if ($op==='preview') {
                $document=$this->store->read('brand');
                abort_unless($document['revision']===(int)$input['revision'],409,'Brand changed; reload before previewing.');
                // Preview exists only in this response; public resolver is not mutated.
                return response()->view('admin.nodeaevor.brand-studio',['document'=>$document,'draft'=>$draft,'preview'=>Brand::resolve($draft,config('app.name'),$directory),'history'=>$this->store->history('brand')])->header('Cache-Control','no-store');
            }
            $this->sessions->stepUp($request,$actor,$input['current_password']??'',true);
            $this->store->publish('brand',$actor->id,(int)$input['revision'],$op,fn()=> $draft);
        } catch (\InvalidArgumentException|\JsonException $e) { throw ValidationException::withMessages(['document'=>$e instanceof \JsonException?'Invalid JSON document.':$e->getMessage()]); }
        return redirect()->route('admin.nodeaevor.brand')->with('status','Brand published. Refresh customer pages to see the revision.');
    }
}
