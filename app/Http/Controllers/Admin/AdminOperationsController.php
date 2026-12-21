<?php
namespace Pterodactyl\Http\Controllers\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\AdminOperationPolicy;
use Pterodactyl\Services\NodeAevor\Stage09\AdminOperations;
final class AdminOperationsController extends Controller
{
 private function authorizeOwner(Request $r,RoleStore $roles,SessionRegistry $sessions):void {
  abort_unless(config('nodeaevor.stage09.admin_operations'),404);$u=$r->user();abort_unless($u&&$u->use_totp&&$sessions->current($r,$u),403);$roles->assertOwner($u->id);
 }
 public function index(Request $r,RoleStore $roles,SessionRegistry $sessions):\Illuminate\View\View {
  $this->authorizeOwner($r,$roles,$sessions);
  return view('admin.nodeaevor.operations',['rows'=>DB::table('nodeaevor_admin_operations')->orderByDesc('created_at')->paginate(50)]);
 }
 public function change(Request $r,RoleStore $roles,SessionRegistry $sessions,AdminOperations $ops):\Illuminate\Http\RedirectResponse {
  $this->authorizeOwner($r,$roles,$sessions);
  $v=$r->validate(['action'=>'required|in:suspend,revoke_sessions,cancel','targets'=>'nullable|string|max:300','expiry'=>'nullable|string|max:16','operation_id'=>'nullable|uuid','reviewed'=>'accepted','current_password'=>'required|string|max:4096']);
  $actor=$r->user();$sessions->stepUp($r,$actor,$v['current_password'],true);
  try{
   if($v['action']==='cancel'){$ops->cancel($actor->id,$v['operation_id']??'');}
   else{$ids=AdminOperationPolicy::ids(preg_split('/[\s,]+/',trim($v['targets']??''),-1,PREG_SPLIT_NO_EMPTY));$due=empty($v['expiry'])?time():AdminOperationPolicy::expiry($v['expiry'],time());if($v['action']==='revoke_sessions'&&!empty($v['expiry']))throw new \InvalidArgumentException('Session revocation cannot be scheduled.');$ops->create($actor->id,$v['action'],$ids,$due);}
  }catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['targets'=>$e->getMessage()]);}
  return redirect()->route('admin.nodeaevor.operations')->with('status','Operation recorded. Review individual receipts for results.');
 }
}
