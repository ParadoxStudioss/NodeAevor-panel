<?php
namespace Pterodactyl\Http\Controllers\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Node;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage10\EnrollmentPolicy;
use Pterodactyl\Http\Controllers\Controller;
final class NodeEnrollmentController extends Controller
{
 public function change(Request $r,RoleStore $roles,SessionRegistry $sessions):\Illuminate\Http\Response {
  abort_unless(config('nodeaevor.stage10.enrollment')&&$r->isSecure()&&str_starts_with((string)config('app.url'),'https://'),404);
  $u=$r->user();abort_unless($u&&$u->use_totp&&$sessions->current($r,$u),403);$roles->assertOwner($u->id);
  $v=$r->validate(['node'=>'required|integer|exists:nodes,id','action'=>'required|in:issue,revoke','current_password'=>'required|string|max:4096']);$sessions->stepUp($r,$u,$v['current_password'],true);
  $token=DB::transaction(function()use($u,$roles,$v){
   $roles->assertOwner($u->id);$node=Node::query()->whereKey($v['node'])->lockForUpdate()->firstOrFail();
   DB::table('nodeaevor_node_enrollments')->where('node_id',$node->id)->whereNull('consumed_at')->whereNull('revoked_at')->update(['revoked_at'=>time()]);
   if($v['action']==='revoke')return null;
   abort_unless($node->scheme==='https',409,'Enrollment requires a TLS node.');
   $token='nae1_'.bin2hex(random_bytes(32));
   DB::table('nodeaevor_node_enrollments')->insert(['node_id'=>$node->id,'actor_id'=>$u->id,'digest'=>EnrollmentPolicy::digest($token),'credential_revision'=>EnrollmentPolicy::revision($node->daemon_token_id,$node->daemon_token),'expires_at'=>time()+600,'created_at'=>now()]);return $token;
  },5);
  return response()->view('admin.nodeaevor.enrollment',['token'=>$token,'node'=>(int)$v['node']])->header('Cache-Control','no-store, private')->header('Referrer-Policy','no-referrer');
 }
}
