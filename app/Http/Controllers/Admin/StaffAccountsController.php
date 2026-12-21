<?php
namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\StaffAccountPolicy;

final class StaffAccountsController extends Controller
{
    private function owner(Request $r, RoleStore $roles, SessionRegistry $sessions): User
    {
        abort_unless(config('nodeaevor.stage09.admin_operations'),404);
        $u=$r->user();abort_unless($u && $u->use_totp && $sessions->current($r,$u),403);
        $roles->assertOwner($u->id);return $u;
    }
    public function index(Request $r, RoleStore $roles, SessionRegistry $sessions): \Illuminate\Http\Response
    {
        $this->owner($r,$roles,$sessions);
        $v=$r->validate(['search'=>'nullable|string|max:80','filter'=>'nullable|in:staff,all']);
        $search=trim($v['search']??'');$filter=$v['filter']??'staff';
        $q=DB::table('users')->where('root_admin',false);
        if($filter==='staff')$q->whereExists(fn($q)=>$q->selectRaw('1')->from('nodeaevor_role_memberships')->whereColumn('user_id','users.id'));
        if($search!=='')$q->where('username','like','%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$search).'%');
        $users=$q->select('id','username','use_totp')->orderBy('id')->paginate(20)->appends(['search'=>$search,'filter'=>$filter]);
        $members=DB::table('nodeaevor_role_memberships as m')->join('nodeaevor_roles as r','m.role_id','=','r.id')->whereIn('m.user_id',$users->pluck('id')->all())->orderBy('m.role_id')->limit(2581)->select('m.user_id','m.role_id','m.expires_at','r.name','r.revision')->get();
        abort_if($members->count()>2580,409,'Role assignment limit exceeded.');
        $byUser=$members->groupBy('user_id');$reviews=[];
        foreach($users as $user){$rows=$byUser->get($user->id,collect());if($rows->count()<=128)$reviews[$user->id]=StaffAccountPolicy::review((int)$user->id,false,(bool)$user->use_totp,$rows);}
        return response()->view('admin.nodeaevor.staff-accounts',compact('users','byUser','reviews','search','filter'))->header('Cache-Control','no-store');
    }
    public function offboard(Request $r,RoleStore $roles,SessionRegistry $sessions): \Illuminate\Http\RedirectResponse
    {
        $actor=$this->owner($r,$roles,$sessions);
        $v=$r->validate(['user_id'=>'required|integer|min:1','review'=>'required|regex:/\A[a-f0-9]{64}\z/','reviewed'=>'accepted','current_password'=>'required|string|max:4096']);
        $sessions->stepUp($r,$actor,$v['current_password'],true);
        $roles->offboard($actor->id,(int)$v['user_id'],$v['review']);
        return redirect()->route('admin.nodeaevor.staff-accounts')->with('status','Staff memberships and scoped credentials revoked. Customer account and files retained.');
    }
}
