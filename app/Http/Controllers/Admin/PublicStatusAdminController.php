<?php
namespace Pterodactyl\Http\Controllers\Admin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Stage15\{PublicStatus,StatusPolicy,Subscriptions};

final class PublicStatusAdminController extends Controller {
 public function __construct(private PublicStatus $status,private RoleStore $roles,private SessionRegistry $sessions){}
 private function actor(Request $r,bool $step=false):int {
  abort_unless(PublicStatus::enabled(),404);$u=$r->user();abort_unless($u&&$u->use_totp&&$this->sessions->current($r,$u),403);$this->roles->assertOwner($u->id);
  if($step){$v=$r->validate(['current_password'=>'required|string|max:4096','reviewed'=>'accepted']);$this->sessions->stepUp($r,$u,$v['current_password'],true);}return (int)$u->id;
 }
 public function index(Request $r):\Illuminate\Http\Response {
  $this->actor($r);$p=DB::table(PublicStatus::PUB)->where('id',1)->first();abort_unless($p,503);
  $sample=['enabled'=>false,'title'=>'Service status','description'=>'Monitored endpoint availability.','accent'=>'#4273cf','logo'=>'mark','support'=>null,'subscriptions'=>false,'history_days'=>90,'groups'=>[['alias'=>'region-a','label'=>'Region A']],'services'=>[],'incidents'=>[],'maintenance'=>[]];
  $draft=json_encode($p->draft?PublicStatus::decode($p->draft):$sample,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
  $audit=DB::table(PublicStatus::AUDIT)->orderByDesc('id')->limit(30)->get(['actor','revision','operation','created_at']);$nodes=DB::table('nodes')->orderBy('id')->limit(500)->get(['id','name']);
  $privateIncidents=DB::table('nodeaevor_incidents')->where('server_id',0)->orderByDesc('opened')->limit(30)->get(['id','node_id','opened','closed','resolution']);
  $counts=DB::table(Subscriptions::TABLE)->selectRaw('state, delivery_state, COUNT(*) AS total')->groupBy('state','delivery_state')->get();
  return response()->view('admin.nodeaevor.public-status',['publication'=>$p,'document'=>$draft,'audit'=>$audit,'nodes'=>$nodes,'counts'=>$counts,'privateIncidents'=>$privateIncidents])->header('Cache-Control','private, no-store');
 }
 public function change(Request $r):\Symfony\Component\HttpFoundation\Response {
  $actor=$this->actor($r);$v=$r->validate(['operation'=>'required|in:preview,draft,publish,unpublish','revision'=>'required|integer|min:0|max:4294967294','document'=>'nullable|string|max:120000','notify'=>'nullable|boolean']);
  try{$input=null;if($v['operation']!=='unpublish'){$input=json_decode($v['document']??'',true,64,JSON_THROW_ON_ERROR);if(!is_array($input))throw new \InvalidArgumentException('Use a JSON object.');$doc=StatusPolicy::document($input,time());if($doc['logo']!=='mark')\Pterodactyl\Services\NodeAevor\Stage09\BrandDocument::normalize(['logo_dark'=>$doc['logo']],public_path('nodeaevor/brand-assets'));}
   if($v['operation']==='preview')return response()->view('nodeaevor.status',['status'=>PublicStatus::preview($doc,time()),'embed'=>false,'incident'=>null,'preview'=>true])->header('Cache-Control','private, no-store');
   $this->actor($r,true);$this->status->change($actor,(int)$v['revision'],$v['operation'],$input,!empty($v['notify']));
  }catch(\InvalidArgumentException|\JsonException $e){throw ValidationException::withMessages(['document'=>'Invalid publication document. Check the field names, limits, public-safe text and ISO 8601 dates.']);}
  return redirect()->route('admin.nodeaevor.public-status')->with('status','Publication operation saved. Public revisions become available after the next projection refresh.');
 }
}
