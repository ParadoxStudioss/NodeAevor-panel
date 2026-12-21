<?php
namespace Pterodactyl\Http\Controllers\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage13\{Communications,CommunicationPolicy};
use Pterodactyl\Services\NodeAevor\Stage14\{Incidents,IncidentAccess,IncidentPolicy,Heartbeat};

final class IncidentController extends Controller {
 public function __construct(private SessionRegistry $sessions,private Incidents $incidents){}
 private function actor(Request $r,bool $write=false):User {
  abort_unless(Incidents::enabled(),404);$u=$r->user();$u=$u?User::query()->find($u->id):null;abort_unless($u&&$u->use_totp&&$this->sessions->current($r,$u),403);
  if($write){abort_unless(Communications::currentOwner((int)$u->id),403);$v=$r->validate(['current_password'=>'required|string|max:4096','reviewed'=>'accepted']);$this->sessions->stepUp($r,$u,$v['current_password'],true);}return $u;
 }
 public function index(Request $r):\Illuminate\Http\Response {
  $u=$this->actor($r);$v=$r->validate(['node'=>'nullable|integer|min:1','state'=>'nullable|in:active,closed','incident'=>'nullable|integer|min:1']);$owner=Communications::currentOwner((int)$u->id);$q=IncidentAccess::history($u);
  if(!empty($v['node']))$q->where('node_id',$v['node']);if(($v['state']??null)==='active')$q->whereNull('closed');elseif(($v['state']??null)==='closed')$q->whereNotNull('closed');
  $rows=$q->orderByDesc('opened')->orderByDesc('id')->paginate(30)->appends($v);$detail=!empty($v['incident'])?IncidentAccess::history($u)->where('id',$v['incident'])->firstOrFail():null;
  $events=$detail?DB::table(Incidents::EVENTS)->where('incident_id',$detail->id)->orderByDesc('revision')->limit(100)->get():[];
  // Operators with node incident-read permission see current impact, not unrelated account names or credentials.
  $impact=$detail?DB::table('servers')->where('node_id',$detail->node_id)->when($detail->server_id,fn($q)=>$q->where('id',$detail->server_id))->orderBy('id')->limit(100)->get(['id','name','status']):[];
  $nodes=IncidentAccess::nodes($u)->orderBy('id')->limit(1000)->get(['id','name']);$maint=DB::table(Incidents::MAINT)->whereIn('node_id',IncidentAccess::nodes($u)->select('nodes.id'))->orderByDesc('id')->limit(100)->get(['id','node_id','starts','ends','state','reason','emergency']);$metrics=array_keys(IncidentPolicy::DEFAULTS);$policies=$owner?DB::table(Incidents::POLICY)->orderBy('node_id')->limit(100)->get():[];$heartbeat=$owner?Heartbeat::inspect():null;
  return response()->view('admin.nodeaevor.incidents',compact('rows','detail','events','impact','nodes','maint','metrics','policies','heartbeat','owner','v'))->header('Cache-Control','private, no-store');
 }
 public function export(Request $r):\Illuminate\Http\JsonResponse {
  $u=$this->actor($r);$v=$r->validate(['node'=>'nullable|integer|min:1']);$q=IncidentAccess::history($u);if(!empty($v['node']))$q->where('node_id',$v['node']);$rows=$q->orderByDesc('id')->limit(501)->get(['id','node_id','server_id','metric','severity','opened','closed','resolution','observed']);abort_if($rows->count()>500,422,'Narrow export to one node or use a paginated feed.');return response()->json(['observed_at'=>time(),'incidents'=>$rows])->header('Cache-Control','private, no-store');
 }
 public function change(Request $r):\Illuminate\Http\RedirectResponse {
  $u=$this->actor($r,true);$v=$r->validate(['operation'=>'required|in:ack,silence,note,close,maintenance,cancel,policy','incident'=>'nullable|integer|min:1','revision'=>'nullable|integer|min:1','note'=>'nullable|string|max:1000','minutes'=>'nullable|integer|min:1|max:1440','node'=>'nullable|integer|min:0','maintenance_id'=>'nullable|integer|min:1','starts'=>'nullable|string|max:32','ends'=>'nullable|string|max:32','reason'=>'nullable|string|max:240','emergency'=>'nullable|boolean','metric'=>'nullable|string|max:32','policy'=>'nullable|string|max:2000']);
  try{switch($v['operation']){
   case 'ack':case 'silence':case 'note':case 'close':abort_unless(!empty($v['incident'])&&!empty($v['revision']),422);$note=isset($v['note'])?CommunicationPolicy::text($v['note'],1000):null;abort_if(in_array($v['operation'],['note','close'],true)&&!$note,422);$this->incidents->operate($u->id,(int)$v['incident'],(int)$v['revision'],$v['operation'],$note,(int)($v['minutes']??60));break;
   case 'maintenance':$start=CommunicationPolicy::date($v['starts']??'');$end=CommunicationPolicy::date($v['ends']??'');$emergency=!empty($v['emergency']);abort_unless(!empty($v['node'])&&$end>max($start,time())&&$end-$start<=7*86400&&$start<=time()+90*86400&&$start>=time()-($emergency?600:60),422,'Invalid maintenance window.');$this->incidents->maintenance($u->id,(int)$v['node'],$start,$end,CommunicationPolicy::text($v['reason']??'',240),$emergency);break;
   case 'cancel':abort_unless(!empty($v['maintenance_id']),422);$this->incidents->cancelMaintenance($u->id,(int)$v['maintenance_id']);break;
   case 'policy':$node=(int)($v['node']??0);$metric=$v['metric']??'';$policy=json_decode($v['policy']??'{}',true,32,JSON_THROW_ON_ERROR);if(!is_array($policy)||($policy!==[]&&array_is_list($policy)))throw new \InvalidArgumentException('Use a JSON policy object.');IncidentPolicy::settings($metric,$policy);DB::transaction(function()use($u,$node,$metric,$policy){DB::table('nodeaevor_ownership')->where('id',1)->lockForUpdate()->first();abort_unless(Communications::currentOwner((int)$u->id),403);if($node)abort_unless(DB::table('nodes')->where('id',$node)->exists(),404);if(!$policy){DB::table(Incidents::POLICY)->where('node_id',$node)->where('metric',$metric)->delete();}else{DB::table(Incidents::POLICY)->updateOrInsert(['node_id'=>$node,'metric'=>$metric],['document'=>json_encode(IncidentPolicy::settings($metric,$policy),JSON_THROW_ON_ERROR)]);}Communications::audit($u->id,'incident_policy',$node);});break;
  }}catch(\InvalidArgumentException|\JsonException $e){throw ValidationException::withMessages(['operation'=>$e->getMessage()]);}
  return redirect()->route('nodeaevor.staff.incidents',isset($v['incident'])?['incident'=>$v['incident']]:[]);
 }
}
