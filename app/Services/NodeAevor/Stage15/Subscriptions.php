<?php
namespace Pterodactyl\Services\NodeAevor\Stage15;
use Illuminate\Support\Facades\{DB,Crypt,Mail};

final class Subscriptions {
 public const TABLE='nodeaevor_status_subscribers', BUDGET='nodeaevor_status_mail_budget';
 /** Caller holds the publication row lock, serializing daily budgets across workers. */
 private static function budget(string $column,int $now,int $limit):bool {$day=intdiv($now,86400)*86400;DB::table(self::BUDGET)->insertOrIgnore(['day'=>$day]);$r=DB::table(self::BUDGET)->where('day',$day)->first();if((int)$r->$column>=$limit)return false;DB::table(self::BUDGET)->where('day',$day)->increment($column);return true;}
 private static function key():string{return (string)config('app.key');}
 public static function configured():bool{return PublicStatus::enabled()&&(bool)config('nodeaevor.stage15.email')&&config('mail.mailers.'.config('mail.default').'.transport')==='smtp'&&SubscriptionPolicy::link((string)config('nodeaevor.stage15.public_url'))!==null;}
 private static function allowed(?object $p):bool{return self::configured()&&$p&&$p->enabled&&$p->subscriptions;}
 private static function publication():?object{return DB::table(PublicStatus::PUB)->where('id',1)->lockForUpdate()->first();}
 /** Non-enumerating requests; publication row serializes the bounded signup budget. */
 public function request(mixed $email):void {
  $email=SubscriptionPolicy::email($email);if(!$email||!self::configured())return;
  DB::transaction(function()use($email){$p=self::publication();if(!self::allowed($p))return;$now=time();$hash=SubscriptionPolicy::digest($email,self::key(),'email');$r=DB::table(self::TABLE)->where('address_hash',$hash)->lockForUpdate()->first();
   if($r&&(SubscriptionPolicy::eligible($r,$now)||($r->state==='pending'&&(int)$r->expires_at>$now)))return;
   if(DB::table(self::TABLE)->count()>=SubscriptionPolicy::LIMIT||!self::budget('signups',$now,50))return;
   if($r)DB::table(self::TABLE)->where('id',$r->id)->delete();$id=bin2hex(random_bytes(16));$secret=bin2hex(random_bytes(32));
   DB::table(self::TABLE)->insert(['id'=>$id,'address_hash'=>$hash,'address'=>Crypt::encryptString($email),'state'=>'pending','confirm_hash'=>SubscriptionPolicy::digest($id.'.'.$secret,self::key(),'confirm'),'confirmation'=>Crypt::encryptString($secret),'created_at'=>$now,'expires_at'=>$now+SubscriptionPolicy::CONFIRM_TTL,'last_revision'=>(int)$p->published_revision,'delivery_state'=>'pending']);
  });
 }
 public function confirm(mixed $token):void {
  $t=SubscriptionPolicy::token($token);if(!$t||!self::configured())return;
  DB::transaction(function()use($t){$p=self::publication();if(!self::allowed($p))return;$r=DB::table(self::TABLE)->where('id',$t[0])->lockForUpdate()->first();$now=time();
   if(!$r||$r->state!=='pending'||(int)$r->expires_at<=$now||!is_string($r->confirm_hash)||!hash_equals($r->confirm_hash,SubscriptionPolicy::digest(implode('.',$t),self::key(),'confirm')))return;
   DB::table(self::TABLE)->where('id',$r->id)->update(['state'=>'confirmed','confirmed_at'=>$now,'expires_at'=>null,'confirm_hash'=>null,'confirmation'=>null,'last_revision'=>(int)$p->published_revision,'delivery_state'=>'idle','claimed_at'=>null]);
  });
 }
 public function unsubscribe(mixed $token):void {
  $t=SubscriptionPolicy::token($token);if(!$t)return;
  if(hash_equals(SubscriptionPolicy::digest($t[0],self::key(),'unsubscribe'),$t[1]))DB::table(self::TABLE)->where('id',$t[0])->delete();
 }
 public function poll():void {
  if(!self::configured())return;$now=time();
  // An interrupted mail transport is ambiguous. Never automatically repeat a claimed revision.
  DB::table(self::TABLE)->where('delivery_state','sending')->where('claimed_at','<',$now-600)->limit(100)->update(['delivery_state'=>'uncertain','confirmation'=>null]);
  for($i=0;$i<3;$i++){
   $claim=DB::transaction(function(){
    $p=self::publication();if(!self::allowed($p))return null;$now=time();
    $r=DB::table(self::TABLE)->where('state','pending')->where('expires_at','>',$now)->where('delivery_state','pending')->orderBy('created_at')->lockForUpdate()->first();$confirm=(bool)$r;
    if(!$r&&(int)$p->notify_revision===(int)$p->published_revision&&(int)$p->notify_revision>0&&DB::table(PublicStatus::SNAP)->where('id',1)->where('revision',$p->published_revision)->where('generated_at','>=',$now-StatusPolicy::FRESH)->exists())$r=DB::table(self::TABLE)->where('state','confirmed')->where('confirmed_at','>',$now-SubscriptionPolicy::CONSENT_TTL)->where('last_revision','<',$p->notify_revision)->where('delivery_state','!=','sending')->orderBy('last_revision')->orderBy('id')->lockForUpdate()->first();
    if(!$r||!self::budget('sends',$now,1000))return null;$rev=(int)$p->published_revision;DB::table(self::TABLE)->where('id',$r->id)->update(['delivery_state'=>'sending','claimed_at'=>$now,'last_revision'=>$rev]);return [$r,$confirm,$rev,$now];
   });if(!$claim)break;[$r,$confirm,$rev,$claimed]=$claim;$result='cancelled';
   try{
    // Recheck the exact generation and consent immediately before transport. In-flight mail cannot be recalled.
    $p=DB::table(PublicStatus::PUB)->where('id',1)->first();$current=DB::table(self::TABLE)->where('id',$r->id)->where('last_revision',$rev)->where('claimed_at',$claimed)->where('delivery_state','sending')->first();
    if(self::allowed($p)&&$current&&(int)$p->published_revision===$rev&&($confirm?$current->state==='pending'&&(int)$current->expires_at>time():SubscriptionPolicy::eligible($current,time())&&(int)$p->notify_revision===$rev&&DB::table(PublicStatus::SNAP)->where('id',1)->where('revision',$rev)->where('generated_at','>=',time()-StatusPolicy::FRESH)->exists())){
     $link=SubscriptionPolicy::link((string)config('nodeaevor.stage15.public_url'));$email=Crypt::decryptString($current->address);$unsub=$current->id.'.'.SubscriptionPolicy::digest($current->id,self::key(),'unsubscribe');
     $body=$confirm?"Confirm your requested status subscription at $link/subscription.\nConfirmation code: ".$current->id.'.'.Crypt::decryptString($current->confirmation)."\nExpires after 24 hours. If you did not request this, ignore this email.":"A reviewed public status update is available at $link.\n";
     $body.="\nTo unsubscribe, visit $link/subscription and enter this code: $unsub\n";
     Mail::raw($body,fn($m)=>$m->to($email)->subject($confirm?'Confirm your status subscription':'Public service status update'));$result='sent';
    }
   }catch(\Throwable){$result='uncertain';} // never log plaintext addresses or confirmation tokens
   DB::table(self::TABLE)->where('id',$r->id)->where('claimed_at',$claimed)->where('last_revision',$rev)->where('delivery_state','sending')->update(['delivery_state'=>$result,'confirmation'=>null]);
  }
 }
 public function prune():void {DB::table(self::BUDGET)->where('day','<',time()-7*86400)->delete();DB::table(self::TABLE)->where(fn($q)=>$q->where('state','pending')->where('expires_at','<=',time()))->orWhere(fn($q)=>$q->where('state','confirmed')->where('confirmed_at','<=',time()-SubscriptionPolicy::CONSENT_TTL))->limit(5000)->delete();}
}
