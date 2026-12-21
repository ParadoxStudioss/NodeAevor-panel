<?php
namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Permissions\ScopedPermissionEvaluator;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage10\FleetPlan;

final class InfrastructureController extends Controller
{
    private function actor(Request $r,SessionRegistry $sessions):\Pterodactyl\Models\User
    {
        abort_unless(config('nodeaevor.stage10.topology'),404);$u=$r->user();
        abort_unless($u&&$u->use_totp&&$sessions->current($r,$u),403);return $u;
    }
    public function index(Request $r,RoleStore $roles,SessionRegistry $sessions,ScopedPermissionEvaluator $policy):\Illuminate\Http\Response
    {
        $u=$this->actor($r,$sessions);$owner=$roles->decide($u,'dashboard.read',[])['reason']==='designated_owner';
        $v=$r->validate(['location'=>'nullable|integer|min:1','search'=>'nullable|string|max:80','state'=>'nullable|in:available,maintenance']);
        $q=DB::table('nodes')->join('locations','nodes.location_id','=','locations.id');
        if(!$owner){
            $grants=$roles->grants($u->id,time());foreach($grants as $g)abort_unless($policy->validGrant($g),403);
            $q->where(function($q)use($grants){$q->whereRaw('1=0');foreach($grants as $g){if($g['action']!=='nodes.read'||($g['expires_at']!==null&&$g['expires_at']<=time()))continue;$scope=$g['scope'];$q->orWhere(function($q)use($scope){if($scope===['global'=>true])$q->whereRaw('1=1');else foreach($scope as $k=>$id)$q->where($k==='node_id'?'nodes.id':'nodes.location_id',$id);});}});
        }
        if(!empty($v['location']))$q->where('nodes.location_id',$v['location']);
        if(!empty($v['search']))$q->where('nodes.name','like','%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$v['search']).'%');
        if(!empty($v['state']))$q->where('nodes.maintenance_mode',$v['state']==='maintenance');
        // Explicit projection; never include hostnames, enrollment keys or connection credentials.
        $nodes=$q->select('nodes.id','nodes.name','nodes.location_id','locations.short as location','nodes.memory','nodes.disk','nodes.memory_overallocate','nodes.disk_overallocate','nodes.maintenance_mode')->orderBy('nodes.id')->paginate(25)->appends($v);
        $ids=$nodes->pluck('id')->all();
        $capacity=DB::table('servers')->whereIn('node_id',$ids)->groupBy('node_id')->selectRaw('node_id, COUNT(*) AS servers, SUM(memory) AS memory, SUM(disk) AS disk, SUM(CASE WHEN memory=0 OR disk=0 THEN 1 ELSE 0 END) AS unbounded')->get()->keyBy('node_id');
        $inbound=DB::table('server_transfers as t')->join('servers as s','s.id','=','t.server_id')->whereIn('t.new_node',$ids)->whereNull('t.successful')->groupBy('t.new_node')->selectRaw('t.new_node, COUNT(*) AS transfers, SUM(s.memory) AS memory, SUM(s.disk) AS disk, SUM(CASE WHEN s.memory=0 OR s.disk=0 THEN 1 ELSE 0 END) AS unbounded')->get()->keyBy('new_node');
        $ports=DB::table('allocations')->whereIn('node_id',$ids)->groupBy('node_id')->selectRaw('node_id, COUNT(*) AS total, SUM(CASE WHEN server_id IS NULL THEN 1 ELSE 0 END) AS free')->get()->keyBy('node_id');
        $events=[];if($owner&&config('nodeaevor.stage10.transfer_history'))$events=DB::table('nodeaevor_transfer_events')->orderByDesc('id')->limit(50)->get(['transfer_id','server_id','source_node','target_node','event','created_at']);
        $fleet=[];if($owner&&\Pterodactyl\Services\NodeAevor\Stage10\FleetExecution::enabled())$fleet=DB::table('nodeaevor_fleet_entries')->orderByDesc('created_at')->limit(100)->get(['batch','server_id','source_node','target_node','transfer_id','state','updated_at']);
        return response()->view('admin.nodeaevor.infrastructure',compact('nodes','capacity','inbound','ports','events','owner','v','fleet'))->header('Cache-Control','no-store');
    }
    public function preview(Request $r,RoleStore $roles,SessionRegistry $sessions):\Illuminate\Http\Response
    {
        $u=$this->actor($r,$sessions);$roles->assertOwner($u->id);
        $v=$r->validate(['source'=>'required|integer|exists:nodes,id','target'=>'required|integer|different:source|exists:nodes,id']);
        $plan=$this->plan($v);
        return response()->view('admin.nodeaevor.evacuation-preview',compact('plan'))->header('Cache-Control','no-store');
    }
    public function execute(Request $r,RoleStore $roles,SessionRegistry $sessions,\Pterodactyl\Services\NodeAevor\Stage10\FleetExecution $fleet):\Illuminate\Http\RedirectResponse
    {
        $u=$this->actor($r,$sessions);$roles->assertOwner($u->id);
        $v=$r->validate(['source'=>'required|integer|exists:nodes,id','target'=>'required|integer|different:source|exists:nodes,id','digest'=>'required|regex:/\A[a-f0-9]{64}\z/','confirm'=>'accepted','current_password'=>'required|string|max:4096']);
        $sessions->stepUp($r,$u,$v['current_password'],true);
        $fleet->create($u->id,$this->plan($v),$v['digest']);
        return redirect()->route('admin.nodeaevor.infrastructure');
    }
    public function cancel(Request $r,RoleStore $roles,SessionRegistry $sessions,\Pterodactyl\Services\NodeAevor\Stage10\FleetExecution $fleet):\Illuminate\Http\RedirectResponse
    {
        $u=$this->actor($r,$sessions);$roles->assertOwner($u->id);abort_unless($fleet::enabled(),404);
        $v=$r->validate(['batch'=>'required|uuid']);$fleet->cancel($u->id,$v['batch']);return redirect()->route('admin.nodeaevor.infrastructure');
    }
    private function plan(array $v):array {
        $target=DB::table('nodes')->where('id',$v['target'])->first(['id','memory','disk','memory_overallocate','disk_overallocate','maintenance_mode']);
        abort_unless($target,404);
        $servers=DB::table('servers')->where('node_id',$v['source'])->orderBy('id')->limit(51)->get(['id','node_id','status','memory','disk']);
        abort_if($servers->count()>50,422,'Select a smaller fleet; this preview supports at most 50 source servers.');
        $counts=DB::table('allocations')->where('node_id',$v['source'])->whereIn('server_id',$servers->pluck('id'))->groupBy('server_id')->selectRaw('server_id, COUNT(*) as ports')->pluck('ports','server_id');
        $pending=DB::table('server_transfers')->whereIn('server_id',$servers->pluck('id'))->whereNull('successful')->pluck('server_id')->all();
        foreach($servers as $s){$s->ports=$counts[$s->id]??0;$s->pending=in_array($s->id,$pending);}
        $available=DB::table('allocations')->where('node_id',$target->id)->whereNull('server_id')->orderBy('id')->limit(10000)->get(['id','node_id','server_id']);
        $bound=DB::table('servers')->where('node_id',$target->id)->get(['memory','disk']);
        $incoming=DB::table('server_transfers as t')->join('servers as s','s.id','=','t.server_id')->where('t.new_node',$target->id)->whereNull('t.successful')->get(['s.memory','s.disk']);
        $all=$bound->concat($incoming);
        $budget=['memory'=>$target->memory,'disk'=>$target->disk,'memory_overallocate'=>$target->memory_overallocate,'disk_overallocate'=>$target->disk_overallocate,'memory_used'=>$all->sum('memory'),'disk_used'=>$all->sum('disk'),'maintenance'=>$target->maintenance_mode,'unbounded'=>$all->contains(fn($s)=>$s->memory<=0||$s->disk<=0)];
        return FleetPlan::evacuation((int)$v['source'],(int)$v['target'],$servers,$available,$budget);
    }
}
