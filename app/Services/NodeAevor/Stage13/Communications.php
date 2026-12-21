<?php
namespace Pterodactyl\Services\NodeAevor\Stage13;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class Communications {
 public const A='nodeaevor_announcements', E='nodeaevor_notice_events', R='nodeaevor_notice_receipts', D='nodeaevor_notice_routes', O='nodeaevor_notice_outbox', P='nodeaevor_notice_preferences';
 public static function enabled():bool{return (bool)config('nodeaevor.stage13.enabled',false);}
 public static function ownerQuery($q,string $column):void {$q->whereExists(fn($q)=>$q->selectRaw('1')->from('nodeaevor_ownership as ow')->join('users as ou','ou.id','=','ow.owner_id')->where('ow.id',1)->where('ow.state','claimed')->where('ou.root_admin',true)->where('ou.use_totp',true)->whereColumn('ow.owner_id',$column));}
 public static function currentOwner(int $actor):bool {return DB::table('nodeaevor_ownership as ow')->join('users as ou','ou.id','=','ow.owner_id')->where('ow.id',1)->where('ow.state','claimed')->where('ow.owner_id',$actor)->where('ou.root_admin',true)->where('ou.use_totp',true)->exists();}
 public static function audit(int $actor,string $op,int $target):void {DB::table('nodeaevor_notice_audit')->insert(['actor'=>$actor,'operation'=>$op,'target'=>$target,'created_at'=>time()]);}
 public function save(int $actor,?int $id,int $revision,array $doc,string $op):int {
  return DB::transaction(function()use($actor,$id,$revision,$doc,$op){
   DB::table('nodeaevor_ownership')->where('id',1)->lockForUpdate()->first();abort_unless(self::currentOwner($actor),403);$old=$id?DB::table(self::A)->where('id',$id)->lockForUpdate()->first():null;
   if(($id&&(!$old||(int)$old->revision!==$revision))||(!$id&&$revision!==0))throw new ConflictHttpException('Announcement changed; reload.');
   if($op==='retract'){if(!$old)throw new \InvalidArgumentException('Missing announcement.');$doc=(array)$old;unset($doc['id'],$doc['revision'],$doc['author'],$doc['state'],$doc['updated_at']);}
   else Audience::validate($doc['scope'],$doc['target']);
   $state=match($op){'draft'=>'draft','publish'=>'published','retract'=>'retracted',default=>throw new \InvalidArgumentException('Invalid operation.')};
   $row=$doc+['state'=>$state,'revision'=>$revision+1,'author'=>$actor,'updated_at'=>time()];
   if($id)DB::table(self::A)->where('id',$id)->update($row);else $id=DB::table(self::A)->insertGetId($row);
   DB::table('nodeaevor_announcement_revisions')->insert(['announcement'=>$id,'revision'=>$revision+1,'actor'=>$actor,'document'=>json_encode($row,JSON_THROW_ON_ERROR),'created_at'=>time()]);
   self::audit($actor,'announcement_'.$op,(int)$id);
   // Pending deliveries reference their original revision; dispatcher rejects withdrawn revisions.
   return (int)$id;
  });
 }
 public function publishDue():void {
  $now=time();$query=DB::table(self::A);self::ownerQuery($query,self::A.'.author');$rows=$query->where('state','published')->where('starts','<=',$now)->where('expires','>',$now)->whereNotExists(fn($q)=>$q->selectRaw('1')->from(self::E)->whereRaw("event_key = CONCAT('announcement:', nodeaevor_announcements.id, ':', nodeaevor_announcements.revision)"))->orderBy('id')->limit(50)->get();
  foreach($rows as $a)DB::transaction(function()use($a,$now){$fresh=DB::table(self::A)->where('id',$a->id)->lockForUpdate()->first();if(!$fresh||(int)$fresh->revision!==(int)$a->revision||!CommunicationPolicy::visible($fresh,$now)||!self::currentOwner((int)$fresh->author))return;
   $this->event('announcement:'.$a->id.':'.$a->revision,'announcement',$a->severity,$a->scope,(int)$a->target,$a->title,$a->body,(int)$a->expires,'announcement.'.$a->topic,(int)$a->id,(int)$a->revision);
  });
 }
 public function maintenanceDue():void {
  $now=time();foreach(['scheduled','start','end'] as $phase){$q=DB::table(self::A)->where('state','published')->where('topic','maintenance');self::ownerQuery($q,self::A.'.author');
   if($phase==='scheduled')$q->where('starts','>',$now);elseif($phase==='start')$q->where('starts','<=',$now)->where('expires','>',$now);else $q->where('expires','<=',$now)->where('expires','>',$now-86400);
   $q->whereNotExists(fn($q)=>$q->selectRaw('1')->from(self::E)->whereRaw("event_key = CONCAT('maintenance:', nodeaevor_announcements.id, ':', nodeaevor_announcements.revision, ?)",[':'.$phase]));
   foreach($q->orderBy('id')->limit(30)->get() as $a)DB::transaction(function()use($a,$phase){$fresh=DB::table(self::A)->where('id',$a->id)->lockForUpdate()->first();if(!$fresh||$fresh->state!=='published'||(int)$fresh->revision!==(int)$a->revision||!self::currentOwner((int)$fresh->author))return;$now=time();if(($phase==='scheduled'&&$fresh->starts<=$now)||($phase==='start'&&!CommunicationPolicy::visible($fresh,$now))||($phase==='end'&&$fresh->expires>$now))return;
    $this->event('maintenance:'.$a->id.':'.$a->revision.':'.$phase,'maintenance',$a->severity,$a->scope,(int)$a->target,'Planned maintenance: '.$phase,'The published maintenance window is '.$phase.' ('.gmdate('Y-m-d H:i',$a->starts).'–'.gmdate('Y-m-d H:i',$a->expires).' UTC). This is a scheduled notice, not verification of actual maintenance.', $phase==='scheduled'?(int)$a->starts:($phase==='start'?(int)$a->expires:$now+86400),'maintenance.'.$phase,(int)$a->id,(int)$a->revision);
   });
  }
 }
 public function event(string $key,string $category,string $severity,string $scope,int $target,string $title,string $body,int $expires,string $kind='event',?int $announcement=null,?int $announcementRevision=null):void {
  if(!self::enabled()||$expires<=time())return;
  if(!in_array($category,CommunicationPolicy::CATEGORIES,true)||!in_array($severity,CommunicationPolicy::SEVERITIES,true)||!preg_match('/\A[a-z0-9:._-]{1,120}\z/',$key))throw new \InvalidArgumentException('Invalid event.');
  CommunicationPolicy::kind($kind);$title=CommunicationPolicy::text($title,160);$body=CommunicationPolicy::text($body,6000);
  try{Audience::validate($scope,$target);}catch(\InvalidArgumentException){return;}
  DB::transaction(function()use($key,$category,$severity,$scope,$target,$title,$body,$expires,$kind,$announcement,$announcementRevision){
   $event=['event_key'=>$key,'event_kind'=>$kind,'announcement_id'=>$announcement,'announcement_revision'=>$announcementRevision,'category'=>$category,'severity'=>$severity,'scope'=>$scope,'target'=>$target,'title'=>$title,'body'=>$body,'created_at'=>time(),'expires'=>$expires];
   if(DB::table(self::E)->insertOrIgnore($event)!==1)return;
   foreach(DB::table(self::D)->where('enabled',true)->where('category',$category)->where('scope',$scope)->where('target',$target)->orderBy('id')->limit(100)->get() as $route){if(Audience::routeMatches($route,(object)$event)&&self::currentOwner((int)$route->author)&&hash_equals($route->binding,Audience::binding($scope,$target)))$this->enqueue($key,(int)$route->id,(int)$route->revision,'external');}
  });
 }
 private function enqueue(string $key,int $route,int $revision,string $kind):void {DB::table(self::O)->insertOrIgnore(['event_key'=>$key,'route_id'=>$route,'route_revision'=>$revision,'kind'=>$kind,'state'=>'queued','due'=>time()]);}
 public function fanoutEmail():void {
  // Cursor lives on each event; bounded recipient batches, no secret email addresses stored.
  $events=DB::table(self::E)->where(fn($q)=>$q->where('category','announcement')->orWhere(fn($q)=>$q->where('event_key','like','incident:%')->whereIn('category',['node','resource']))->orWhere(fn($q)=>$q->where('event_key','like','incident-maintenance:%')->where('category','maintenance')))->where('expires','>',time())->where('email_done',false)->orderBy('id')->limit(10)->get();
  foreach($events as $e)DB::transaction(function()use($e){$e=DB::table(self::E)->where('id',$e->id)->lockForUpdate()->first();if($e->email_done)return;
   if(!$this->eventCurrent($e)){DB::table(self::E)->where('id',$e->id)->update(['email_done'=>true]);return;}
   $ids=DB::table(self::P)->where('email',true)->where('user_id','>',$e->email_cursor)->orderBy('user_id')->limit(100)->pluck('user_id');
   foreach($ids as $id){if($this->eligibleEvent($e,(int)$id))$this->enqueue($e->event_key,(int)$id,0,'email');}
   DB::table(self::E)->where('id',$e->id)->update(['email_cursor'=>$ids->last()??$e->email_cursor,'email_done'=>$ids->count()<100]);
  });
 }
 public function eventCurrent(object $e):bool {
  if($e->expires<=time())return false;
  if(\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled()&&str_starts_with($e->event_key,'source:health:'))return false;
  if(str_starts_with($e->event_key,'incident:')){if(!\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled())return false; $id=(int)explode(':',$e->event_key)[1];$incident=DB::table(\Pterodactyl\Services\NodeAevor\Stage14\Incidents::HISTORY)->where('id',$id)->where($e->scope==='server'?'server_id':'node_id',$e->target)->first();if(!$incident||($incident->closed!==null&&!str_ends_with($e->event_kind,'.recovery')&&!str_ends_with($e->event_kind,'.operator_close')))return false;}
  if(str_starts_with($e->event_key,'incident-maintenance:')){
   if(!\Pterodactyl\Services\NodeAevor\Stage14\Incidents::enabled())return false;
   $parts=explode(':',$e->event_key);$m=DB::table(\Pterodactyl\Services\NodeAevor\Stage14\Incidents::MAINT)->where('id',(int)($parts[1]??0))->where('node_id',$e->target)->first();
   if(!$m)return false;$phase=$parts[2]??'';
   if(!match($phase){'scheduled'=>$m->state==='scheduled'&&$m->starts>time(),'start'=>$m->state==='active'&&$m->ends>time(),'end'=>$m->state==='ended','cancel'=>$m->state==='cancelled',default=>false})return false;
  }
  if($e->scope==='internal')return true;
  try{Audience::validate($e->scope,(int)$e->target);}catch(\InvalidArgumentException){return false;}
  if(!$e->announcement_id)return true;
  $a=DB::table(self::A)->where('id',$e->announcement_id)->where('revision',$e->announcement_revision)->where('state','published')->first();
  return $a&&self::currentOwner((int)$a->author)&&($e->category!=='announcement'||CommunicationPolicy::visible($a,time()));
 }
 public function eligibleEvent(object $event,int $user):bool {if(!$this->eventCurrent($event))return false;$q=DB::table(self::E)->where('id',$event->id);Audience::apply($q,$user,true);return $q->exists();}
 public function route(int $actor,?int $id,int $revision,array $v):void {
  DB::transaction(function()use($actor,$id,$revision,$v){DB::table('nodeaevor_ownership')->where('id',1)->lockForUpdate()->first();abort_unless(self::currentOwner($actor),403);$old=$id?DB::table(self::D)->where('id',$id)->lockForUpdate()->first():null;if(($id&&(!$old||(int)$old->revision!==$revision))||(!$id&&$revision!==0))throw new ConflictHttpException('Route changed; reload.');
   if(!$id&&DB::table(self::D)->count()>=100)throw new \InvalidArgumentException('Maximum 100 destinations; reuse a disabled route.');Audience::validate($v['scope'],$v['target']);if(!in_array($v['category'],CommunicationPolicy::CATEGORIES,true)||!in_array($v['severity'],CommunicationPolicy::SEVERITIES,true))throw new \InvalidArgumentException('Invalid route.');
   $url=$v['url']??'';if($url===''){if(!$old||$old->channel!==$v['channel'])throw new \InvalidArgumentException('Endpoint required.');$secret=$old->secret;}else{CommunicationPolicy::destination($url,$v['channel']);$secret=Crypt::encryptString($url);}
   $row=['author'=>$actor,'event_kind'=>CommunicationPolicy::kind($v['event_kind']??'all'),'binding'=>Audience::binding($v['scope'],$v['target']),'options'=>json_encode(CommunicationPolicy::options($v),JSON_THROW_ON_ERROR),'name'=>CommunicationPolicy::text($v['name'],80),'channel'=>$v['channel'],'category'=>$v['category'],'severity'=>$v['severity'],'scope'=>$v['scope'],'target'=>$v['target'],'secret'=>$secret,'enabled'=>$v['enabled'],'revision'=>$revision+1,'created_at'=>time()];
   if($id)DB::table(self::D)->where('id',$id)->update($row);else $id=DB::table(self::D)->insertGetId($row);self::audit($actor,'route_save',(int)$id);
  });
 }
 public function testRoute(int $actor,int $id,int $revision):void {
  DB::transaction(function()use($actor,$id,$revision){abort_unless(self::currentOwner($actor),403);$route=DB::table(self::D)->where('id',$id)->where('revision',$revision)->where('enabled',true)->lockForUpdate()->first();if(!$route)throw new ConflictHttpException('Route changed or disabled.');$key='test:'.(string)\Illuminate\Support\Str::uuid();DB::table(self::E)->insert(['event_key'=>$key,'event_kind'=>'test','category'=>$route->category,'severity'=>$route->severity,'scope'=>'internal','target'=>0,'title'=>'NodeAevor test','body'=>'Explicit operator test. No customer data.','created_at'=>time(),'expires'=>time()+600]);$this->enqueue($key,$id,$revision,'test');self::audit($actor,'route_test',$id);});
 }
 public function prune():void {
  if(!self::enabled())return;
  DB::table(self::E)->where('expires','<',time()-90*86400)->whereNull('redacted_at')->whereNotExists(fn($q)=>$q->selectRaw('1')->from(self::O)->whereColumn(self::O.'.event_key',self::E.'.event_key')->whereIn('state',['queued','sending']))->orderBy('id')->limit(500)->update(['title'=>'Archived event','body'=>'Content retention elapsed.','redacted_at'=>time()]);
 }
 public function retry(int $actor,int $id):void { // explicit operator accepts possibility of duplicate
  DB::transaction(function()use($actor,$id){abort_unless(self::currentOwner($actor),403);$row=DB::table(self::O)->where('id',$id)->lockForUpdate()->first();if(!DeliveryState::retryable($row))throw new ConflictHttpException('Delivery cannot be retried.');DB::table(self::O)->where('id',$id)->update(['state'=>'queued','due'=>time(),'lease'=>null]);self::audit($actor,'delivery_retry',$id);});
 }
}
