<?php
namespace Pterodactyl\Services\NodeAevor\Stage09;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SecurityEventLog;
use Pterodactyl\Services\Servers\SuspensionService;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** No deletion or automatic retries. Remote effects with a lost result are explicitly uncertain. */
final class AdminOperations
{
 public function __construct(private RoleStore $roles,private SuspensionService $suspension){}
 public function create(int $actor,string $action,array $ids,int $due):string {
  $ids=AdminOperationPolicy::ids($ids);if(!in_array($action,['suspend','revoke_sessions'],true))throw new \InvalidArgumentException('Unsupported operation.');
  $batch=(string)Str::uuid();
  DB::transaction(function()use($actor,$action,$ids,$due,$batch){
   $this->roles->assertOwner($actor);
   foreach($ids as $id){
    $data=['id'=>(string)Str::uuid(),'batch'=>$batch,'actor_id'=>$actor,'action'=>$action,'state'=>'scheduled','due_at'=>$due,'created_at'=>now(),'updated_at'=>now()];
    if($action==='suspend'){
     $server=Server::query()->whereKey($id)->lockForUpdate()->firstOrFail();
     if($server->status!==null||$server->transfer()->exists()||DB::table('nodeaevor_admin_operations')->where('server_id',$id)->whereIn('state',['scheduled','claimed','uncertain'])->exists())throw new ConflictHttpException('Server unavailable or an earlier operation is unresolved.');
     $data+=['server_id'=>$id,'owner_id'=>$server->owner_id,'node_id'=>$server->node_id];
    }else{
     $user=User::query()->whereKey($id)->lockForUpdate()->firstOrFail();
     if($user->root_admin||$id===$actor||!config('nodeaevor.sessions.enabled'))throw new ConflictHttpException('Only non-administrative accounts with tracked sessions may be targeted.');
     $data['target_user_id']=$id;
    }
    DB::table('nodeaevor_admin_operations')->insert($data);
   }
  });return $batch;
 }
 public function cancel(int $actor,string $id):void {
  DB::transaction(function()use($actor,$id){$this->roles->assertOwner($actor);if(DB::table('nodeaevor_admin_operations')->where('id',$id)->where('state','scheduled')->update(['state'=>'cancelled','updated_at'=>now()])!==1)throw new ConflictHttpException('Only an undispatched operation can be cancelled.');});
 }
 public function poll():void {
  if(!config('nodeaevor.stage09.admin_operations'))return;
  $ids=DB::table('nodeaevor_admin_operations')->where('state','scheduled')->where('due_at','<=',time())->orderBy('due_at')->limit(25)->pluck('id');
  foreach($ids as $id)$this->execute($id);
 }
 private function execute(string $id):void {
  // Commit before dispatch. A process crash cannot replay an already claimed effect.
  $claimed=DB::table('nodeaevor_admin_operations')->where('id',$id)->where('state','scheduled')->where('due_at','<=',time())->update(['state'=>'claimed','updated_at'=>now()]);if($claimed!==1)return;
  try{
   DB::transaction(function()use($id){
    $preview=DB::table('nodeaevor_admin_operations')->where('id',$id)->first();
    if(!$preview||$preview->state!=='claimed')return;
    try{$this->roles->assertOwner((int)$preview->actor_id);}catch(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException){$this->finish($id,'denied');return;}
    $row=DB::table('nodeaevor_admin_operations')->where('id',$id)->lockForUpdate()->first();
    if(!$row||$row->state!=='claimed'||$row->actor_id!==$preview->actor_id)return;
    if($row->action==='suspend'){
     $server=Server::query()->whereKey($row->server_id)->lockForUpdate()->first();
     $scheduled=clone $row;$scheduled->state='scheduled';
     if(!$server||!AdminOperationPolicy::eligible($scheduled,$server,time())||$server->transfer()->exists()){$this->finish($id,'conflict');return;}
     $this->suspension->toggle($server,SuspensionService::ACTION_SUSPEND);
    }elseif($row->action==='revoke_sessions'){
     $user=User::query()->whereKey($row->target_user_id)->lockForUpdate()->first();
     if(!$user||$user->root_admin||!config('nodeaevor.sessions.enabled')){$this->finish($id,'denied');return;}
     // Bounded per-account revocation; no credentials or session binding values in the receipt.
     $sessions=DB::table('nodeaevor_sessions')->where('user_id',$user->id)->whereNull('revoked_at')->lockForUpdate()->limit(501)->pluck('id');
     if($sessions->count()>500){$this->finish($id,'conflict');return;}
     foreach($sessions as $session){DB::table('nodeaevor_sessions')->where('id',$session)->update(['revoked_at'=>time()]);SecurityEventLog::append($user->id,'account.session.revoked',$session);}
    }else{$this->finish($id,'denied');return;}
    $this->finish($id,'acknowledged');
   });
  }catch(\Throwable){$this->finish($id,'uncertain');}
 }
 private function finish(string $id,string $state):void {DB::table('nodeaevor_admin_operations')->where('id',$id)->where('state','claimed')->update(['state'=>$state,'updated_at'=>now()]);}
}
