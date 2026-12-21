<?php
namespace Pterodactyl\Http\Controllers\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Stage13\{Audience,CommunicationPolicy,Communications};
final class CommunicationsController extends Controller {
 public function __construct(private Communications $communications,private RoleStore $roles,private SessionRegistry $sessions){}
 private function actor(Request $r,bool $step=false):int {
  abort_unless(Communications::enabled(),404);$u=$r->user();abort_unless($u&&$u->use_totp&&$this->sessions->current($r,$u),403);$this->roles->assertOwner($u->id);
  if($step){$v=$r->validate(['current_password'=>'required|string|max:4096','reviewed'=>'accepted']);$this->sessions->stepUp($r,$u,$v['current_password'],true);}return (int)$u->id;
 }
 private function page(Request $r,?array $preview=null):\Illuminate\Http\Response {
  $id=(int)$r->query('edit',0);$routeId=(int)$r->query('route',0);
  $routes=DB::table(Communications::D)->orderByDesc('id')->paginate(20,['id','revision','name','channel','category','event_kind','severity','scope','target','enabled','options','author'],'routes_page');
  return response()->view('admin.nodeaevor.communications',[
    'announcements'=>DB::table(Communications::A)->orderByDesc('id')->paginate(20,['id','title','topic','state','scope','target','starts','expires','revision','author'],'ann_page'),
    'edit'=>$id?DB::table(Communications::A)->where('id',$id)->first():null,'preview'=>$preview,
    'revisions'=>$id?DB::table('nodeaevor_announcement_revisions')->where('announcement',$id)->orderByDesc('revision')->limit(30)->get(['revision','actor','created_at']):[],
    'routes'=>$routes,'editRoute'=>$routeId?DB::table(Communications::D)->where('id',$routeId)->first(['id','revision','name','channel','category','event_kind','severity','scope','target','enabled','options']):null,
    'deliveries'=>DB::table(Communications::O)->orderByDesc('id')->paginate(25,['id','event_key','route_id','route_revision','kind','state','attempts','due','message_id'],'delivery_page'),
    'attempts'=>DB::table('nodeaevor_notice_attempts')->orderByDesc('started')->limit(40)->get(['id','outbox_id','started','finished','state','http_code']),
    'audit'=>DB::table('nodeaevor_notice_audit')->orderByDesc('id')->limit(40)->get(),
    'categories'=>CommunicationPolicy::CATEGORIES,'severities'=>CommunicationPolicy::SEVERITIES,'scopes'=>['global','user','role','server','node','location'],
  ])->header('Cache-Control','private, no-store');
 }
 public function index(Request $r):\Illuminate\Http\Response {$this->actor($r);return $this->page($r);}
 public function announcement(Request $r):\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse {
  $actor=$this->actor($r);$v=$r->validate(['operation'=>'required|in:preview,draft,publish,retract','id'=>'nullable|integer|min:1','revision'=>'required|integer|min:0|max:4294967294']);$doc=[];
  try{if($v['operation']!=='retract'){$d=$r->validate(['topic'=>'required|in:general,maintenance,release,policy','title'=>'required|string|max:160','body'=>'required|string|max:6000','scope'=>'required|in:global,user,role,server,node,location','target'=>'nullable|integer|min:0','severity'=>'required|in:info,warning,critical','starts'=>'required|string|max:32','expires'=>'required|string|max:32','pinned'=>'nullable|boolean','required_ack'=>'nullable|boolean','link'=>'nullable|in:/,/account']);$doc=CommunicationPolicy::document($d,time());Audience::validate($doc['scope'],$doc['target']);}
   if($v['operation']==='preview')return $this->page($r,$doc+['id'=>$v['id']??null,'revision'=>(int)$v['revision']]);
   $this->actor($r,true);$id=$this->communications->save($actor,isset($v['id'])?(int)$v['id']:null,(int)$v['revision'],$doc,$v['operation']);return redirect()->route('admin.nodeaevor.communications',['edit'=>$id])->with('status','Announcement revision saved.');
  }catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['announcement'=>$e->getMessage()]);}
 }
 public function destination(Request $r):\Illuminate\Http\RedirectResponse {
  $actor=$this->actor($r,true);$v=$r->validate(['id'=>'nullable|integer|min:1','revision'=>'required|integer|min:0|max:4294967294','name'=>'required|string|max:80','channel'=>'required|in:discord,webhook','category'=>'required|in:'.implode(',',CommunicationPolicy::CATEGORIES),'event_kind'=>'required|string|max:80','severity'=>'required|in:info,warning,critical','scope'=>'required|in:global,user,role,server,node,location','target'=>'nullable|integer|min:0','secret'=>'nullable|string|max:2048','enabled'=>'nullable|boolean','mention_role'=>'nullable|string|max:22','display_name'=>'nullable|string|max:80','avatar'=>'nullable|boolean','incident_edit'=>'nullable|boolean']);
  $v['target']=$v['scope']==='global'?0:(int)($v['target']??0);$v['url']=$v['secret']??'';$v['enabled']=!empty($v['enabled']);unset($v['secret']);
  try{$this->communications->route($actor,isset($v['id'])?(int)$v['id']:null,(int)$v['revision'],$v);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['destination'=>$e->getMessage()]);}
  return redirect()->route('admin.nodeaevor.communications')->with('status','Route revision saved.');
 }
 public function test(Request $r):\Illuminate\Http\RedirectResponse {$actor=$this->actor($r,true);$v=$r->validate(['id'=>'required|integer|min:1','revision'=>'required|integer|min:1']);$this->communications->testRoute($actor,(int)$v['id'],(int)$v['revision']);return redirect()->route('admin.nodeaevor.communications')->with('status','Test queued; delivery is not yet confirmed.');}
 public function retry(Request $r):\Illuminate\Http\RedirectResponse {$actor=$this->actor($r,true);$v=$r->validate(['id'=>'required|integer|min:1','duplicate_risk'=>'accepted']);$this->communications->retry($actor,(int)$v['id']);return redirect()->route('admin.nodeaevor.communications')->with('status','Retry queued; duplicates are possible.');}
}
