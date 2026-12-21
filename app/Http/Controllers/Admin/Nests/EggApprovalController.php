<?php
namespace Pterodactyl\Http\Controllers\Admin\Nests;
use Illuminate\Http\Request;
use Pterodactyl\Models\Egg;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Stage09\EggApproval;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
final class EggApprovalController extends Controller
{
 public function __invoke(Request $request,Egg $egg,RoleStore $roles,SessionRegistry $sessions):\Illuminate\Http\RedirectResponse {
  abort_unless(EggApproval::enabled(),404);$actor=$request->user();abort_unless($actor&&$actor->use_totp&&$sessions->current($request,$actor),403);$roles->assertOwner($actor->id);
  $v=$request->validate(['action'=>'required|in:approve,revoke','digest'=>'required|regex:/\A[a-f0-9]{64}\z/','reviewed'=>'accepted','current_password'=>'required|string|max:4096']);$sessions->stepUp($request,$actor,$v['current_password'],true);
  EggApproval::change($egg,$actor->id,$v['digest'],$v['action'],$roles);
  return redirect()->route('admin.nests.egg.view',$egg->id)->with('status','Egg review recorded. Changes to the effective configuration require a new review.');
 }
}
