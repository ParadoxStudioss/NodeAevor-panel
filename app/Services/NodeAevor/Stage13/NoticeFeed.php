<?php
namespace Pterodactyl\Services\NodeAevor\Stage13;
use Illuminate\Support\Facades\DB;
final class NoticeFeed {
 private function announcements(int $user,bool $history=false){$q=DB::table(Communications::A)->where('state','published')->where('starts','<=',time())->where('expires','>',$history?time()-90*86400:time());Communications::ownerQuery($q,Communications::A.'.author');Audience::apply($q,$user);return $q;}
 private function events(int $user,bool $history=false){$q=DB::table(Communications::E)->where('category','!=','announcement')->where('expires','>',$history?time()-90*86400:time());$q->where(fn($q)=>$q->whereNull('announcement_id')->orWhereExists(function($q){$q->selectRaw('1')->from(Communications::A.' as parent')->whereColumn('parent.id',Communications::E.'.announcement_id')->whereColumn('parent.revision',Communications::E.'.announcement_revision')->where('parent.state','published');Communications::ownerQuery($q,'parent.author');}));Audience::apply($q,$user,true);return $q;}
 private function receipts($q,int $user,string $prefix,string $table,string $revision):void {
  $q->leftJoin(Communications::R.' as receipt',function($join)use($user,$prefix,$table,$revision){$join->on('receipt.notice','=',DB::raw("CONCAT('$prefix', $table.id)"))->on('receipt.revision','=',DB::raw($revision))->where('receipt.user_id','=',$user);});
 }
 public function list(int $user,string $filter,int $page,string $category='all',bool $summary=false):array {
  $a=$this->announcements($user);$e=$this->events($user);$this->receipts($a,$user,'a:',Communications::A,Communications::A.'.revision');$this->receipts($e,$user,'e:',Communications::E,'1');
  $pref=DB::table(Communications::P)->where('user_id',$user)->first();$muted=$pref?json_decode($pref->muted,true,32,JSON_THROW_ON_ERROR):[];
  $e->whereNotIn('category',array_values(array_diff($muted,['security'])));
  $unread=(clone $a)->whereNull('receipt.read_at')->whereNull('receipt.archived_at')->count()+(clone $e)->whereNull('receipt.read_at')->whereNull('receipt.archived_at')->count();
  $banners=(clone $a)->where(fn($q)=>$q->where('required_ack',true)->whereNull('receipt.acked_at')->orWhere(fn($q)=>$q->where('pinned',true)->whereNull('receipt.archived_at')))->orderByDesc('required_ack')->orderByDesc(Communications::A.'.id')->limit(5)->get([Communications::A.'.*','receipt.acked_at']);
  $bannerProjection=$banners->map(fn($a)=>['notice'=>'a:'.$a->id,'revision'=>(int)$a->revision,'title'=>$a->title,'body'=>$a->body,'severity'=>$a->severity,'required_ack'=>(bool)$a->required_ack,'acked_at'=>$a->acked_at,'link'=>$a->link]);
  if($summary)return ['unread'=>$unread,'banners'=>$bannerProjection,'now'=>time()];
  if(in_array($filter,['archived','history'],true)){$a=$this->announcements($user,true);$e=$this->events($user,true);$this->receipts($a,$user,'a:',Communications::A,Communications::A.'.revision');$this->receipts($e,$user,'e:',Communications::E,'1');$e->whereNotIn('category',array_values(array_diff($muted,['security'])));}
  foreach([$a,$e] as $q){if($filter==='archived')$q->whereNotNull('receipt.archived_at');elseif($filter!=='history'){$q->whereNull('receipt.archived_at');if($filter==='unread')$q->whereNull('receipt.read_at');}}
  if($category!=='all'){if($category!=='announcement')$a->whereRaw('1=0');$e->where('category',$category);}
  // UNION preserves a single deterministic timeline with bounded page reads.
  $a->selectRaw("CONCAT('a:',nodeaevor_announcements.id) as notice,nodeaevor_announcements.revision as revision,'announcement' as category,title,body,severity,starts as occurred_at,expires,pinned,required_ack,link,receipt.read_at,receipt.acked_at,receipt.archived_at");
  $e->selectRaw("CONCAT('e:',nodeaevor_notice_events.id) as notice,1 as revision,category,title,body,severity,created_at as occurred_at,expires,0 as pinned,0 as required_ack,NULL as link,receipt.read_at,receipt.acked_at,receipt.archived_at");
  $items=DB::query()->fromSub($a->unionAll($e),'feed')->orderByDesc('pinned')->orderByDesc('occurred_at')->orderByDesc('notice')->offset(($page-1)*25)->limit(26)->get();$more=$items->count()>25;
  return ['items'=>$items->take(25)->map(fn($v)=>array_merge((array)$v,['revision'=>(int)$v->revision,'required_ack'=>(bool)$v->required_ack,'pinned'=>(bool)$v->pinned,'occurred_at'=>(int)$v->occurred_at,'expired'=>(int)$v->expires<=time()]))->values(),'more'=>$more,'unread'=>$unread,'banners'=>$bannerProjection,'preferences'=>['email'=>(bool)($pref->email??false),'muted'=>$muted],'now'=>time()];
 }
 public function change(int $user,string $notice,int $revision,string $op):void {
  DB::transaction(function()use($user,$notice,$revision,$op){[$type,$id]=explode(':',$notice);$history=in_array($op,['archive','restore','read','unread'],true);$q=$type==='a'?$this->announcements($user,$history):$this->events($user,$history);$item=$q->where('id',(int)$id)->lockForUpdate()->first();abort_unless($item&&($type==='a'?(int)$item->revision=== $revision:$revision===1),404);
   $pref=DB::table(Communications::P)->where('user_id',$user)->first();if($type==='e'&&$item->category!=='security'&&$pref&&in_array($item->category,json_decode($pref->muted,true,32,JSON_THROW_ON_ERROR),true))abort(404);
   $key=['user_id'=>$user,'notice'=>$notice,'revision'=>$revision];DB::table(Communications::R)->insertOrIgnore($key);$r=DB::table(Communications::R)->where($key)->lockForUpdate()->first();$now=time();
   if($op==='archive'&&$type==='a'&&$item->required_ack&&!$r->acked_at&&$item->expires>time())abort(409,'Acknowledge this revision before archiving.');
   $values=match($op){'read'=>['read_at'=>$r->read_at??$now],'unread'=>['read_at'=>null],'ack'=>$type==='a'&&$item->required_ack?['acked_at'=>$r->acked_at??$now,'read_at'=>$r->read_at??$now]:abort(422),'archive'=>['archived_at'=>$r->archived_at??$now],'restore'=>['archived_at'=>null],default=>abort(422)};DB::table(Communications::R)->where($key)->update($values);
  });
 }
}
