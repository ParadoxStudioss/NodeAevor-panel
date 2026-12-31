<?php
namespace Pterodactyl\Http\Controllers\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\Node;
use Pterodactyl\Services\NodeAevor\Permissions\{RoleStore,ScopedPermissionEvaluator};
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage12\Workspace;
use Illuminate\Pagination\LengthAwarePaginator;
use Pterodactyl\Services\NodeAevor\Stage11\{Monitor,Projection,TelemetryPolicy};

final class NodeMonitoringController extends Controller {
 private function query(Request $r,RoleStore $roles,SessionRegistry $sessions,ScopedPermissionEvaluator $policy) {
  abort_unless(Monitor::enabled(),404);
  $u = $r->user();
  abort_unless($u, 403);
  $freshUser = \Pterodactyl\Models\User::query()->useWritePdo()->find($u->id);
  abort_unless($freshUser, 403);
  $q = Node::query();

  // Web monitoring uses the Panel's login and global MFA middleware.
  // Exporter tokens and scoped staff retain their separate policies.
  if ($freshUser->root_admin && $u->root_admin && $r->hasSession()
      && !$r->bearerToken() && $r->user('web')?->id === $freshUser->id) {
      abort_if($sessions->enabled() && !$sessions->current($r, $freshUser), 403);

      return $q;
  }

  abort_unless($u->use_totp && $freshUser->use_totp && $sessions->current($r, $freshUser), 403);
  if($roles->decide($u,'dashboard.read',[])['reason']==='designated_owner')return $q;
  $g=$roles->grants($u->id,time());foreach($g as $grant)abort_unless($policy->validGrant($grant),403);
  $q->where(function($q)use($g){$q->whereRaw('1=0');foreach($g as $grant){if($grant['action']!=='nodes.metrics.read'||($grant['expires_at']!==null&&$grant['expires_at']<=time()))continue;$q->orWhere(function($q)use($grant){$s=$grant['scope'];if($s===['global'=>true])$q->whereRaw('1=1');else foreach($s as $key=>$id)$q->where($key==='node_id'?'id':'location_id',$id);});}});return $q;
 }
 private function project(Node $node,?object $h):array {
  if($h&&$h->binding!==Monitor::binding($node))$h=null;
  $now=time();$sample=Monitor::decode($h->sample??null);$metrics=Monitor::decode($h->metrics??null);$inventory=Monitor::decode($h->inventory??null);
  $probeFresh = $h && $h->observed_at <= $now && $now - $h->observed_at < Monitor::stale();
  $fresh = $probeFresh && $h->outcome === 'ok' && $h->mode === 'fork'
      && Monitor::expiresAt((int) $h->observed_at, $sample, $metrics, $now) > $now;
  return ['id'=>$node->id,'name'=>$node->name,'location_id'=>$node->location_id,'created_at'=>$node->created_at,'health'=>TelemetryPolicy::visibleHealth($h?(array)$h:null,$now,$node->maintenance_mode,Monitor::stale()),'mode'=>$h->mode??'unknown','outcome'=>$h->outcome??'unknown','observed_at'=>$h->observed_at??null,'heartbeat'=>$h->heartbeat??null,'latency'=>$h->latency??null,'probe_fresh'=>(bool)$probeFresh,'fresh'=>(bool)$fresh,'sampled_at'=>$sample['sampled_at']??null,'metrics'=>$metrics,'inventory'=>$inventory,'cpu_model'=>$sample['cpu_model']??null,'kernel'=>$sample['kernel']??($inventory['kernel']??null),'memory'=>$sample['memory']??null,'swap'=>$sample['swap']??null,'filesystem'=>$sample['filesystem']??null,'root_filesystem'=>$sample['root_filesystem']??null,'configured_memory'=>$node->memory,'configured_disk'=>$node->disk,'memory_overallocate'=>$node->memory_overallocate,'disk_overallocate'=>$node->disk_overallocate];
 }
 private function list($nodes):array {$states=DB::table('nodeaevor_node_health')->whereIn('node_id',$nodes->pluck('id'))->get()->keyBy('node_id');$out=[];foreach($nodes as $node)$out[]=$this->project($node,$states->get($node->id));return $out;}
 private function reservations(array $ids):array {
  $reserved=DB::table('servers')->whereIn('node_id',$ids)->groupBy('node_id')->selectRaw('node_id, COUNT(*) AS servers, SUM(memory) AS memory, SUM(disk) AS disk, SUM(CASE WHEN memory=0 OR disk=0 THEN 1 ELSE 0 END) AS unbounded')->get()->keyBy('node_id');
  $incoming=DB::table('server_transfers as t')->join('servers as s','s.id','=','t.server_id')->whereIn('t.new_node',$ids)->whereNull('t.successful')->groupBy('t.new_node')->selectRaw('t.new_node, COUNT(*) AS servers, SUM(s.memory) AS memory, SUM(s.disk) AS disk, SUM(CASE WHEN s.memory=0 OR s.disk=0 THEN 1 ELSE 0 END) AS unbounded')->get()->keyBy('new_node');return [$reserved,$incoming];
 }
 public function index(Request $r,RoleStore $roles,SessionRegistry $sessions,ScopedPermissionEvaluator $policy):\Illuminate\Http\Response {
  $q=$this->query($r,$roles,$sessions,$policy);$v=$r->validate(['location'=>'nullable|integer|min:1','search'=>'nullable|string|max:80','health'=>'nullable|in:'.implode(',',Workspace::HEALTH),'sort'=>'nullable|in:id,name,location,health,cpu,memory,filesystem,latency','direction'=>'nullable|in:asc,desc','compare'=>'nullable|array|max:3','compare.*'=>'integer|min:1|distinct','page'=>'nullable|integer|min:1|max:10000']);
  $locations=DB::table('locations')->whereIn('id',(clone $q)->select('location_id')->distinct())->orderBy('short')->pluck('short','id');
  if(!empty($v['location']))$q->where('location_id',$v['location']);if(!empty($v['search']))$q->where('name','like','%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$v['search']).'%');
  // Bounded server-side projection of all matching authorized nodes, never a page-only aggregate.
  $all=$q->orderBy('id')->limit(Workspace::MAX_NODES+1)->get();abort_if($all->count()>Workspace::MAX_NODES,422,'Narrow the location or name filter to at most 1,000 nodes. No partial fleet aggregate is shown.');
  $items=[];foreach($all->chunk(50) as $chunk){foreach($this->list($chunk) as $item){$item['metrics']=['ratios'=>$item['metrics']['ratios']??[]];foreach(['inventory','memory','swap','filesystem','root_filesystem','cpu_model','kernel'] as $unused)unset($item[$unused]);$items[]=$item;}}if(!empty($v['health']))$items=array_values(array_filter($items,fn($i)=>Workspace::health($i)===$v['health']));$fleet=Workspace::fleet($items);$items=Workspace::sort($items,$v['sort']??'name',$v['direction']??'asc');
  $page=min(max(1,(int)($v['page']??1)),max(1,(int)ceil(count($items)/25)));$v['page']=$page;$nodes=new LengthAwarePaginator(array_slice($items,($page-1)*25,25),count($items),25,$page,['path'=>$r->url()]);$items=$nodes->items();
  $compare=[];if(!empty($v['compare'])){$selected=$this->query($r,$roles,$sessions,$policy)->whereIn('id',$v['compare'])->orderBy('id')->get();$compare=$this->list($selected);$v['compare']=array_column($compare,'id');}$nodes->appends(array_diff_key($v,['page'=>true]));
  [$reserved,$incoming]=$this->reservations(array_values(array_unique(array_merge(array_column($items,'id'),array_column($compare,'id')))));$owner=$roles->decide($r->user(),'dashboard.read',[])['reason']==='designated_owner';$observed=time();$stale=Monitor::stale();$fleetReturn=$v;
  return response()->view('admin.nodeaevor.monitoring',compact('nodes','items','fleet','reserved','incoming','locations','v','compare','owner','observed','stale','fleetReturn'))->header('Cache-Control','private, no-store')->header('Vary','Cookie');
 }
 public function detail(Request $r,RoleStore $roles,SessionRegistry $sessions,ScopedPermissionEvaluator $policy,int $id):\Illuminate\Http\Response {
  $node=$this->query($r,$roles,$sessions,$policy)->findOrFail($id);$v=$r->validate(['hours'=>'nullable|in:6,24,168,720','series'=>'nullable|string|max:100','fleet'=>'nullable|array:location,search,health,sort,direction,compare,page','fleet.location'=>'nullable|integer|min:1','fleet.search'=>'nullable|string|max:80','fleet.health'=>'nullable|in:'.implode(',',Workspace::HEALTH),'fleet.sort'=>'nullable|in:id,name,location,health,cpu,memory,filesystem,latency','fleet.direction'=>'nullable|in:asc,desc','fleet.compare'=>'nullable|array|max:3','fleet.compare.*'=>'integer|min:1|distinct','fleet.page'=>'nullable|integer|min:1|max:10000']);$fleetReturn=$v['fleet']??[];$hours=(int)($v['hours']??24);$h=DB::table('nodeaevor_node_health')->where('node_id',$id)->first();$item=$this->project($node,$h);$end=intdiv(time(),3600)*3600;
  $rows=DB::table('nodeaevor_node_rollups')->where('node_id',$id)->whereBetween('hour',[$end-($hours-1)*3600,$end])->orderBy('hour')->limit(720)->get(['hour','samples','ratios','probe_count','probe_ok','latency_count','latency_sum']);$history=[];
  foreach($rows as $row)$history[]=['hour'=>(int)$row->hour,'samples'=>(int)$row->samples,'ratios'=>Monitor::decode($row->ratios),'series'=>[],'probe_count'=>(int)$row->probe_count,'probe_ok'=>(int)$row->probe_ok,'latency_count'=>(int)$row->latency_count,'latency_sum'=>(float)$row->latency_sum,'latency_ms'=>$row->latency_count>0?$row->latency_sum/$row->latency_count:null];
  $complete=array_values(array_filter($history,fn($p)=>$p['hour']<$end));$trend=$complete&&$complete[count($complete)-1]['hour']===$end-3600?TelemetryPolicy::trend(array_slice($complete,-24),'filesystem'):null;
  $events=DB::table('nodeaevor_node_health_events')->where('node_id',$id)->orderByDesc('id')->limit(50)->get(['observed_at','kind','state']);$raw=DB::table('nodeaevor_node_samples')->where('node_id',$id)->orderByDesc('sampled_at')->limit(15)->get(['sampled_at','metrics']);foreach($raw as $row)$row->metrics=Monitor::decode($row->metrics);
  $series=$v['series']??null;abort_if($series!==null&&!Workspace::metricAllowed($series),422,'Invalid device series.');$options=[];$selectedSeries=[];
  // Stream bounded chunks: do not retain all 1,600 possible device series for 720 hours in PHP memory.
  DB::table('nodeaevor_node_rollups')->where('node_id',$id)->whereBetween('hour',[$end-($hours-1)*3600,$end])->orderBy('hour','desc')->chunk(12,function($chunk)use(&$options,&$selectedSeries,$series){foreach($chunk as $row){$decoded=Monitor::decode($row->series);foreach(Workspace::metricOptions([['series'=>$decoded]]) as $key=>$label){if(count($options)<64)$options[$key]=$label;}if($series!==null&&isset($decoded[$series]))$selectedSeries[(int)$row->hour]=[$series=>$decoded[$series]];}return $series!==null||count($options)<64;});
  if($series!==null){abort_unless(str_contains($series,':')&&$selectedSeries,422,'Select an observed device series.');$options[$series]=$series;foreach($history as &$row)$row['series']=$selectedSeries[$row['hour']]??[];unset($row);}ksort($options);$charts=[];foreach(array_merge(['cpu','memory','filesystem','latency'],$series?[$series]:[]) as $key)$charts[$key]=Workspace::chart($history,$end,$hours,$key);
  [$reserved,$incoming]=$this->reservations([$id]);$assigned=$reserved->get($id);$inbound=$incoming->get($id);$target=['node_id'=>(int)$node->id,'location_id'=>(int)$node->location_id];$owner=$roles->decide($r->user(),'dashboard.read',[])['reason']==='designated_owner';$ports=null;
  if($roles->decide($r->user(),'nodes.allocations.read',$target)['allowed'])$ports=DB::table('allocations')->where('node_id',$id)->selectRaw('COUNT(*) AS total, SUM(CASE WHEN server_id IS NULL THEN 1 ELSE 0 END) AS free')->first();
  $serversQuery=DB::table('servers')->where('node_id',$id);if(!$owner){$clauses=\Pterodactyl\Services\NodeAevor\Stage09\StaffInventory::clauses($roles->grants($r->user()->id,time()),time());$serversQuery->where(function($q)use($clauses,$id,$node){$q->whereRaw('1=0');foreach($clauses as $scope){if($scope===['global'=>true]){$q->orWhereRaw('1=1');continue;}if((isset($scope['node_id'])&&$scope['node_id']!==$id)||(isset($scope['location_id'])&&$scope['location_id']!==(int)$node->location_id))continue;if(isset($scope['server_id']))$q->orWhere('id',$scope['server_id']);else $q->orWhereRaw('1=1');}});}$servers=$serversQuery->orderBy('id')->limit(50)->get(['id','name','status','memory','disk']);
  $minuteEnd=intdiv(time(),60)*60;$recent=DB::table('nodeaevor_node_samples')->where('node_id',$id)->whereBetween('sampled_at',[$minuteEnd-59*60,$minuteEnd])->orderByDesc('sampled_at')->limit(121)->get(['sampled_at','metrics']);$minutes=[];if($recent->count()<=120)foreach($recent as $row)$minutes[]=['sampled_at'=>(int)$row->sampled_at,'metrics'=>['ratios'=>Monitor::decode($row->metrics)['ratios']??[]]];$liveChart=Workspace::minuteChart($minutes,$minuteEnd,'cpu');
  $location=DB::table('locations')->where('id',$node->location_id)->value('short');$observed=time();$stale=Monitor::stale();
  return response()->view('admin.nodeaevor.monitor-detail',compact('item','history','trend','hours','events','raw','charts','liveChart','options','series','assigned','inbound','ports','servers','owner','location','observed','stale','fleetReturn'))->header('Cache-Control','private, no-store')->header('Vary','Cookie');
 }
 public function hour(Request $r,RoleStore $roles,SessionRegistry $sessions,ScopedPermissionEvaluator $policy,int $id):\Illuminate\Http\JsonResponse {
  $node=$this->query($r,$roles,$sessions,$policy)->findOrFail($id);$v=$r->validate(['hour'=>'required|integer|min:1']);$hour=(int)$v['hour'];abort_if($hour%3600!==0||$hour>time()||$hour<time()-366*86400,422);$row=DB::table('nodeaevor_node_rollups')->where('node_id',$node->id)->where('hour',$hour)->first();abort_unless($row,404);$series=[];foreach(Monitor::decode($row->series??null) as $key=>$r)if($r['weight']>0)$series[$key]=['mean'=>$r['sum']/$r['weight'],'count'=>$r['count'],'weight'=>$r['weight']];return response()->json(['hour'=>$hour,'sample_windows'=>$row->samples,'probe_count'=>$row->probe_count,'probe_ok'=>$row->probe_ok,'latency_ms'=>$row->latency_count>0?$row->latency_sum/$row->latency_count:null,'ratios'=>Monitor::decode($row->ratios),'series'=>$series],200,['Cache-Control'=>'no-store']);
 }
 public function export(Request $r):\Illuminate\Http\Response {
  abort_unless(Monitor::enabled()&&$r->isSecure(),404);$ids=Projection::exporterScope($r->bearerToken(),config('nodeaevor.stage11.exporter_hash'),config('nodeaevor.stage11.exporter_nodes'));abort_unless($ids,404);$nodes=Node::query()->whereIn('id',$ids)->orderBy('id')->limit(25)->get();return response(Projection::prometheus($this->list($nodes)),200,['Content-Type'=>'text/plain; version=0.0.4; charset=utf-8','Cache-Control'=>'no-store']);
 }
}
