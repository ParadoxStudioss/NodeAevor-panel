<?php
namespace Pterodactyl\Http\Controllers\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Contracts\Console\Kernel;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\SettingsRevision;
final class SettingsHistoryController extends Controller
{
    private function actor(Request $request,RoleStore $roles,SessionRegistry $sessions):\Pterodactyl\Models\User{
        abort_unless(config('nodeaevor.stage09.settings_audit'),404);$actor=$request->user();abort_unless($actor&&$actor->use_totp&&$sessions->current($request,$actor),403);$roles->assertOwner($actor->id);return $actor;
    }
    public function index(Request $request,RoleStore $roles,SessionRegistry $sessions):\Illuminate\View\View{
        $this->actor($request,$roles,$sessions);return view('admin.nodeaevor.settings-history',['events'=>DB::table('nodeaevor_settings_events')->orderByDesc('id')->paginate(25)]);
    }
    public function rollback(Request $request,RoleStore $roles,SessionRegistry $sessions,SettingsRevision $service,Kernel $kernel):\Illuminate\Http\RedirectResponse{
        $actor=$this->actor($request,$roles,$sessions);$data=$request->validate(['event'=>'required|integer|min:1','current_password'=>'required|string|max:4096']);$sessions->stepUp($request,$actor,$data['current_password'],true);$service->rollback($actor->id,(int)$data['event']);$code=$kernel->call('queue:restart');return redirect()->route('admin.nodeaevor.settings-history')->with('status',$code===0?'Supported settings restored; queue restart requested.':'Settings restored; operator must restart queue workers.');
    }
}
