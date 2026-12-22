<?php
namespace Pterodactyl\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage09\StaffInventory;

final class StaffOverviewController extends Controller
{
    public function __invoke(Request $request, RoleStore $roles, SessionRegistry $sessions): \Illuminate\Http\Response
    {
        abort_unless(config('nodeaevor.stage09.staff_overview'),404);
        $actor=$request->user();
        abort_unless($actor && $actor->use_totp && $sessions->current($request,$actor),403);
        $decision=$roles->decide($actor,'dashboard.read',[]);
        abort_unless($decision['allowed'],403);
        $groups=\Pterodactyl\Services\NodeAevor\Permissions\CustomerGroupScope::enabled();
        $clauses=$decision['reason']==='designated_owner' ? [['global'=>true]] : StaffInventory::clauses($roles->grants($actor->id,time()),time(),$groups);
        $query=DB::table('servers')->join('nodes','nodes.id','=','servers.node_id');
        if ($groups) $query->leftJoin('nodeaevor_customer_group_members as cg','cg.user_id','=','servers.owner_id');
        if ($clauses!==[['global'=>true]]) {
            $query->where(function($q) use($clauses,$groups){
                $q->whereRaw('1 = 0');
                $columns=['server_id'=>'servers.id','node_id'=>'servers.node_id','location_id'=>'nodes.location_id'];
                if ($groups) $columns['customer_group_id']='cg.group_id';
                foreach($clauses as $scope) $q->orWhere(function($inner)use($scope,$columns){foreach($scope as $key=>$id)$inner->where($columns[$key],$id);});
            });
        }
        $input=$request->validate(['search'=>'nullable|string|max:100','state'=>'nullable|in:'.implode(',',StaffInventory::STATES)]);
        $search=trim($input['search']??'');
        if($search!=='') $query->where('servers.name','like','%'.str_replace(['%','_'],['\\%','\\_'],$search).'%');
        $state=$input['state']??'';
        if($state==='installed')$query->whereNull('servers.status');
        elseif($state!=='')$query->where('servers.status',$state);
        $servers=$query->select('servers.id','servers.name','servers.status')->orderBy('servers.id')->paginate(25)->appends(['search'=>$search,'state'=>$state]);
        return response()->view('admin.nodeaevor.staff-overview',['servers'=>$servers,'search'=>$search,'state'=>$state,'states'=>StaffInventory::STATES])->header('Cache-Control','no-store');
    }
}
