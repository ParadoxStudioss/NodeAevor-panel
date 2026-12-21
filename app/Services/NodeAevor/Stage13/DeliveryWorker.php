<?php
namespace Pterodactyl\Services\NodeAevor\Stage13;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
final class DeliveryWorker {
 public function __construct(private Communications $communications,private WebhookTransport $transport){}
 public function poll():void {
  if(!Communications::enabled())return;
  // A crash after the reservation could mean that the remote service received the message. Never replay it automatically.
  $stale=DB::table(Communications::O)->where('state','sending')->where('lease','<',time())->limit(100)->pluck('id');
  foreach($stale as $id)DB::transaction(function()use($id){$r=DB::table(Communications::O)->where('id',$id)->lockForUpdate()->first();if(!DeliveryState::stale($r,time()))return;DB::table(Communications::O)->where('id',$id)->update(['state'=>'uncertain','lease'=>null]);DB::table('nodeaevor_notice_attempts')->where('id',$r->attempt_id)->update(['state'=>'uncertain','finished'=>time()]);});
  app(EventBridge::class)->poll();$this->communications->publishDue();$this->communications->maintenanceDue();$this->communications->fanoutEmail();
  $ids=DB::table(Communications::O)->where('state','queued')->where('due','<=',time())->orderBy('due')->orderBy('id')->limit(4)->pluck('id');foreach($ids as $id)$this->deliver((int)$id);
  \Pterodactyl\Services\NodeAevor\Stage14\Incidents::beat('delivery',time());
 }
 public function deliver(int $id):void {
  if(!Communications::enabled())return;
  $claim=DB::transaction(function()use($id){
   $candidate=DB::table(Communications::O)->where('id',$id)->first();if(!DeliveryState::claimable($candidate,time()))return null;
   // Serialize external sends per route. A different worker must not PATCH the same incident message concurrently.
   if($candidate->kind==='external')DB::table(Communications::D)->where('id',$candidate->route_id)->lockForUpdate()->first();
   $row=DB::table(Communications::O)->where('id',$id)->lockForUpdate()->first();if(!DeliveryState::claimable($row,time()))return null;
   if($row->kind==='external'&&DB::table(Communications::O)->where('route_id',$row->route_id)->where('kind','external')->where('state','sending')->where('id','!=',$id)->lockForUpdate()->first(['id']))return null;
   $token=(string)Str::uuid();DB::table(Communications::O)->where('id',$id)->update(['state'=>'sending','attempts'=>$row->attempts+1,'lease'=>time()+120,'attempt_id'=>$token]);DB::table('nodeaevor_notice_attempts')->insert(['id'=>$token,'outbox_id'=>$id,'started'=>time(),'state'=>'sending']);$row->attempt_id=$token;$row->attempts++;return $row;
  },3);if(!$claim)return;
  $state='cancelled';$retry=0;$code=null;$message=null;
  try {
   $event=DB::table(Communications::E)->where('event_key',$claim->event_key)->first();
   if($event&&$this->communications->eventCurrent($event)){
    if($claim->kind==='email'){
     $prefs=DB::table(Communications::P)->where('user_id',$claim->route_id)->where('email',true)->first();$email=DB::table('users')->where('id',$claim->route_id)->value('email');
     if($prefs&&$email&&$this->communications->eligibleEvent($event,(int)$claim->route_id)){
      if(config('mail.mailers.'.config('mail.default').'.transport')==='smtp'){Mail::raw($event->body,fn($m)=>$m->to($email)->subject(str_replace(["\r","\n"],' ',$event->title)));$state='sent';}else{$state='failed';}
     }
    }else{
     $route=DB::table(Communications::D)->where('id',$claim->route_id)->where('revision',$claim->route_revision)->where('enabled',true)->first();
     if($route&&Communications::currentOwner((int)$route->author)&&($claim->kind==='test'||(Audience::routeMatches($route,$event)&&hash_equals($route->binding,Audience::binding($event->scope,(int)$event->target))))){$url=Crypt::decryptString($route->secret);$options=$claim->kind==='test'?[]:json_decode($route->options,true,32,JSON_THROW_ON_ERROR);$edit=null;
      if($claim->kind==='external'&&$route->channel==='discord'&&!empty($options['incident_edit'])&&preg_match('/\Aincident:([0-9]+):[0-9]+\z/',$event->event_key,$m)&&(str_ends_with($event->event_kind,'.escalation')||str_ends_with($event->event_kind,'.recovery'))){
       $edit=DB::table(Communications::O.' as o')->join(Communications::E.' as e','e.event_key','=','o.event_key')->where('o.event_key','like','incident:'.$m[1].':%')->where('o.route_id',$claim->route_id)->where('o.route_revision',$claim->route_revision)->where('o.kind','external')->where('o.state','sent')->where('e.event_kind','like','%.open')->whereNotNull('o.message_id')->value('o.message_id');
      }
      $result=$this->transport->send($url,$route->channel,$event,$options,$edit);$code=$result['code'];$message=$result['message'];[$state,$retry]=CommunicationPolicy::result($code,$result['retry'],$claim->attempts);}
    }
   }
  }catch(\Throwable){$state='uncertain';} // do not log exceptions that might contain the endpoint token or email address
  DB::transaction(function()use($claim,$state,$retry,$code,$message){$r=DB::table(Communications::O)->where('id',$claim->id)->lockForUpdate()->first();if(!DeliveryState::finalizable($r,$claim->attempt_id))return;DB::table(Communications::O)->where('id',$claim->id)->update(['state'=>$state,'lease'=>null,'due'=>time()+$retry,'message_id'=>$message]);DB::table('nodeaevor_notice_attempts')->where('id',$claim->attempt_id)->update(['finished'=>time(),'state'=>$state,'http_code'=>$code]);});
 }
}
