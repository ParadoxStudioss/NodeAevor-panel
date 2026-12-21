<?php
namespace Pterodactyl\Http\Controllers\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\ReviewedTemplate;
use Pterodactyl\Services\NodeAevor\Stage09\ClonePolicy;
use Pterodactyl\Services\Servers\ServerCreationService;
use Pterodactyl\Http\Controllers\Controller;
final class ServerCloneController extends Controller
{
 private function owner(Request $r,RoleStore $roles,SessionRegistry $sessions):void {
  abort_unless(config('nodeaevor.stage09.templates_enabled'),404);$u=$r->user();abort_unless($u&&$u->use_totp&&$sessions->current($r,$u),403);$roles->assertOwner($u->id);
 }
 public function review(Request $r,Server $server,RoleStore $roles,SessionRegistry $sessions):\Illuminate\View\View {
  $this->owner($r,$roles,$sessions);$manifest=ReviewedTemplate::fromServer($server);
  return view('admin.nodeaevor.clone',['source'=>$server,'manifest'=>$manifest,'digest'=>ClonePolicy::reviewDigest($server->id,$server->owner_id,$server->node_id,$manifest)]);
 }
 public function create(Request $r,Server $server,RoleStore $roles,SessionRegistry $sessions,ServerCreationService $creation):\Illuminate\Http\RedirectResponse {
  $this->owner($r,$roles,$sessions);
  $v=$r->validate(['digest'=>'required|regex:/\A[a-f0-9]{64}\z/','name'=>'required|string|max:191','allocation_id'=>'required|integer|exists:allocations,id','target_node'=>'nullable|integer|exists:nodes,id','reviewed'=>'accepted','current_password'=>'required|string|max:4096']);$sessions->stepUp($r,$r->user(),$v['current_password'],true);
  $server=$server->fresh();$manifest=ReviewedTemplate::fromServer($server);
  abort_unless(hash_equals(ClonePolicy::reviewDigest($server->id,$server->owner_id,$server->node_id,$manifest),$v['digest']),409,'Source configuration changed. Review it again.');
  $egg=ReviewedTemplate::verify($manifest);
  $defaults=$egg->variables()->get(['env_variable','default_value'])->pluck('default_value','env_variable')->all();
  $target=(int)($v['target_node']??$server->node_id);abort_unless($target===$server->node_id||config('nodeaevor.stage10.offline_migration'),403);
  $params=ClonePolicy::params($manifest,$server->owner_id,$target,(int)$v['allocation_id'],$v['name'],$egg->nest_id,$defaults,$egg->startup);
  $clone=$creation->handle($params);
  return redirect()->route('admin.servers.view',$clone->id);
 }
 public function dataPlan(Request $r,Server $server,RoleStore $roles,SessionRegistry $sessions):\Illuminate\Http\Response {
  $this->owner($r,$roles,$sessions);
  $v=$r->validate(['destination'=>'required|integer|min:1','cross_node'=>'nullable|boolean','tree'=>'required|string|max:128','files'=>'required|string|max:524288','reviewed'=>'accepted','current_password'=>'required|string|max:4096']);
  $sessions->stepUp($r,$r->user(),$v['current_password'],true);
  try {
   $plan=DB::transaction(function()use($server,$v,$roles,$r){
    $roles->assertOwner($r->user()->id);
    $rows=Server::query()->whereIn('id',[$server->id,(int)$v['destination']])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    $source=$rows->get($server->id);$target=$rows->get((int)$v['destination']);
    abort_unless($source&&$target&&!$source->transfer()->exists()&&!$target->transfer()->exists(),409,'Server state changed.');
    return \Pterodactyl\Services\NodeAevor\Stage09\DataClonePlan::build($source,$target,$v['tree'],json_decode($v['files'],true,16,JSON_THROW_ON_ERROR),config('nodeaevor.stage10.offline_migration')&&($v['cross_node']??false));
   });
  }catch(\InvalidArgumentException|\JsonException $e){throw \Illuminate\Validation\ValidationException::withMessages(['files'=>$e->getMessage()]);}
  $bytes=json_encode($plan,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
  abort_if(strlen($bytes)>524288,422,'Reviewed manifest exceeds transport budget.');
  return response($bytes,200,['Content-Type'=>'application/json','Content-Disposition'=>'attachment; filename="nodeaevor-clone-plan.json"','Cache-Control'=>'no-store','X-Content-SHA256'=>hash('sha256',$bytes)]);
 }

}
