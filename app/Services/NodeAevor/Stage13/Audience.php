<?php
namespace Pterodactyl\Services\NodeAevor\Stage13;
use Illuminate\Support\Facades\DB;
final class Audience {
 public static function apply($q,int $user,bool $incidentStaff=false):void {
  $q->where(function($q)use($user,$incidentStaff){$q->where('scope','global')->orWhere(fn($q)=>$q->where('scope','user')->where('target',$user));
   $q->orWhere(fn($q)=>$q->where('scope','role')->whereIn('target',DB::table('nodeaevor_role_memberships')->where('user_id',$user)->whereExists(fn($q)=>$q->selectRaw('1')->from('users')->where('id',$user)->where('use_totp',true))->where(fn($q)=>$q->whereNull('expires_at')->orWhere('expires_at','>',time()))->select('role_id')));
   foreach(['server'=>'s.id','node'=>'s.node_id','location'=>'n.location_id'] as $scope=>$column){$q->orWhere(function($q)use($scope,$column,$user){$q->where('scope',$scope)->whereIn('target',DB::table('servers as s')->join('nodes as n','n.id','=','s.node_id')->where(fn($q)=>$q->where('s.owner_id',$user)->orWhereExists(fn($q)=>$q->selectRaw('1')->from('subusers as sub')->whereColumn('sub.server_id','s.id')->where('sub.user_id',$user)))->select($column));});}
   if($incidentStaff&&\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled()){
    // Only incident events; existing general announcement/notification scope stays unchanged.
    $actor=\Pterodactyl\Models\User::query()->find($user);
    if($actor&&$actor->use_totp){$nodes=\Pterodactyl\Services\NodeAevor\Stage14\IncidentAccess::nodes($actor);$q->orWhere(fn($q)=>$q->where(fn($q)=>$q->where('event_key','like','incident:%')->orWhere('event_key','like','incident-maintenance:%'))->where('scope','node')->whereIn('target',(clone $nodes)->select('nodes.id')));$q->orWhere(fn($q)=>$q->where('event_key','like','incident:%')->where('scope','server')->whereIn('target',DB::table('servers')->whereIn('node_id',(clone $nodes)->select('nodes.id'))->select('id')));}
   }
  });
 }
 public static function validate(string $scope,int $target):void {if($scope==='global')return;$table=['user'=>'users','role'=>'nodeaevor_roles','server'=>'servers','node'=>'nodes','location'=>'locations'][$scope]??null;if(!$table||!DB::table($table)->where('id',$target)->exists())throw new \InvalidArgumentException('Audience does not exist.');}
 public static function binding(string $scope,int $target):string {
  self::validate($scope,$target);
  $identity=match($scope){
   'server'=>DB::table('servers as s')->join('nodes as n','n.id','=','s.node_id')->where('s.id',$target)->first(['s.owner_id','s.node_id','n.location_id']),
   'node'=>DB::table('nodes')->where('id',$target)->first(['uuid','location_id']),
   'role'=>DB::table('nodeaevor_roles')->where('id',$target)->first(['revision']),
   default=>['id'=>$target],
  };if(!$identity)throw new \InvalidArgumentException('Audience is unavailable.');return hash('sha256',json_encode([$scope,$target,$identity],JSON_THROW_ON_ERROR));
 }
 public static function routeMatches(object $route,object $event):bool {return $route->enabled&&$route->category===$event->category&&(($route->event_kind??'all')==='all'||$route->event_kind===$event->event_kind)&&($route->severity==='info'||$route->severity===$event->severity||($route->severity==='warning'&&$event->severity==='critical'))&&$route->scope===$event->scope&&(int)$route->target===(int)$event->target;}
}
