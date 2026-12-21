<?php
namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\{AdminDocumentStore,ModuleRegistry,ModuleLifecycle,InventoryModuleV11,LifecycleHistory};

final class ModuleInventoryReportController extends Controller
{
    public function __invoke(Request $request, RoleStore $roles, SessionRegistry $sessions, AdminDocumentStore $store): \Illuminate\Http\JsonResponse
    {
        abort_unless(config('nodeaevor.stage09.module_manager')&&!config('nodeaevor.stage09.module_safe_mode'),404);
        $actor=$request->user();abort_unless($actor&&$actor->use_totp&&$sessions->current($request,$actor),403);$roles->assertOwner($actor->id);
        $state=$store->read('modules')['payload'];$id=ModuleLifecycle::INVENTORY;
        abort_unless(ModuleRegistry::active($state,$id,false)&&($state['installed'][$id]['version']??null)==='1.1.0'&&ModuleRegistry::release($id,'1.1.0'),404);
        $events=[];
        if(LifecycleHistory::enabled()) {
            $rows=DB::table('nodeaevor_install_events')->whereIn('event',['callback_success','callback_failure','dispatch_uncertain'])->orderByDesc('id')->limit(50)->get(['server_id','event','created_at']);
            foreach($rows as $row){$event=InventoryModuleV11::event(['server_id'=>(int)$row->server_id,'event'=>$row->event,'created_at'=>$row->created_at]);if($event!==null)$events[]=$event;}
        }
        return response()->json(['module'=>$id,'version'=>'1.1.0','history_available'=>LifecycleHistory::enabled(),'events'=>$events],200,['Cache-Control'=>'no-store']);
    }
}
