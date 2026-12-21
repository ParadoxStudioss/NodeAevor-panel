<?php
namespace Pterodactyl\Http\Controllers\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
final class InfrastructureGroupsController extends Controller
{
 private function owner(Request $r,RoleStore $roles,SessionRegistry $sessions):int {abort_unless(config('nodeaevor.stage10.groups'),404);$u=$r->user();abort_unless($u&&$u->use_totp&&$sessions->current($r,$u),403);$roles->assertOwner($u->id);return $u->id;}
 public function index(Request $r,RoleStore $roles,SessionRegistry $sessions):\Illuminate\Http\Response {
  $this->owner($r,$roles,$sessions);$groups=DB::table('nodeaevor_server_groups')->orderBy('id')->paginate(25);$members=DB::table('nodeaevor_server_group_members as m')->join('servers as s','s.id','=','m.server_id')->whereIn('m.group_id',$groups->pluck('id'))->orderBy('s.id')->get(['m.group_id','s.id','s.name','s.node_id'])->groupBy('group_id');return response()->view('admin.nodeaevor.groups',compact('groups','members'))->header('Cache-Control','no-store');
 }
 public function change(Request $r,RoleStore $roles,SessionRegistry $sessions):\Illuminate\Http\RedirectResponse {
  $actor=$this->owner($r,$roles,$sessions);$v=$r->validate(['action'=>'required|in:create,replace,delete','group'=>'required_unless:action,create|nullable|integer|min:1','name'=>'required_unless:action,delete|nullable|string|max:80','servers'=>'nullable|string|max:2048','reviewed'=>'accepted','current_password'=>'required|string|max:4096']);$sessions->stepUp($r,$r->user(),$v['current_password'],true);
  $ids=[];if(trim($v['servers']??'')!==''){foreach(explode(',',$v['servers']) as $id){$id=trim($id);abort_unless(preg_match('/\A[1-9][0-9]{0,9}\z/',$id)&&!isset($ids[$id]),422,'Use distinct comma-separated server IDs.');$ids[$id]=(int)$id;}}abort_if(count($ids)>50,422,'At most 50 members per group.');
  DB::transaction(function()use($roles,$actor,$v,$ids){$roles->assertOwner($actor);$group=null;if($v['action']!=='create')$group=DB::table('nodeaevor_server_groups')->where('id',$v['group'])->lockForUpdate()->first();abort_if($v['action']!=='create'&&!$group,404);if($v['action']==='delete'){DB::table('nodeaevor_server_groups')->where('id',$group->id)->delete();return;}
   abort_unless(preg_match('/\A[\pL\pN ._-]{1,80}\z/u',$v['name']),422,'Invalid group name.');abort_unless(Server::query()->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get(['id'])->count()===count($ids),409,'Server inventory changed.');
   $id=$group?$group->id:DB::table('nodeaevor_server_groups')->insertGetId(['name'=>$v['name'],'actor_id'=>$actor,'created_at'=>now(),'updated_at'=>now()]);if($group){DB::table('nodeaevor_server_groups')->where('id',$id)->update(['name'=>$v['name'],'updated_at'=>now()]);DB::table('nodeaevor_server_group_members')->where('group_id',$id)->delete();}foreach($ids as $server)DB::table('nodeaevor_server_group_members')->insert(['group_id'=>$id,'server_id'=>$server]);
  },5);return redirect()->route('admin.nodeaevor.groups');
 }
}
