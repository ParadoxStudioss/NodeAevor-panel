<?php
namespace Pterodactyl\Services\NodeAevor\Stage14;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Stage13\Communications;

final class IncidentAccess {
 public static function nodes(User $user) {
  $q=DB::table('nodes');if(!$user->use_totp)return $q->whereRaw('1=0');if(Communications::currentOwner((int)$user->id))return $q;
  try{$grants=app(RoleStore::class)->grants((int)$user->id,time());}catch(\Throwable){return $q->whereRaw('1=0');}
  return $q->where(function($q)use($grants){$q->whereRaw('1=0');foreach($grants as $g){if($g['action']!=='nodes.incidents.read'||($g['expires_at']!==null&&$g['expires_at']<=time()))continue;$scope=$g['scope'];$q->orWhere(function($q)use($scope){if($scope===['global'=>true])$q->whereRaw('1=1');else{foreach($scope as $k=>$id){if(!in_array($k,['node_id','location_id'],true)){$q->whereRaw('1=0');continue;}$q->where($k==='node_id'?'nodes.id':'nodes.location_id',$id);}}});}});
 }
 public static function history(User $user){return DB::table(Incidents::HISTORY)->whereIn('node_id',self::nodes($user)->select('nodes.id'))->where(fn($q)=>$q->where('server_id',0)->orWhereExists(fn($q)=>$q->selectRaw('1')->from('servers')->whereColumn('servers.id',Incidents::HISTORY.'.server_id')->whereColumn('servers.node_id',Incidents::HISTORY.'.node_id')));}
}
