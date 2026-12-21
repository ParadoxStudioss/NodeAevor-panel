<?php
namespace Pterodactyl\Tests\Integration\NodeAevor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\Stage13\{Communications,NoticeFeed,DeliveryWorker,WebhookTransport};
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Requires the disposable, fully migrated MySQL test database; never targets a live webhook. */
final class CommunicationsTest extends IntegrationTestCase {
 use DatabaseTransactions;
 public function testRevisionTargetReceiptsAndRevokedDelivery():void {
  config(['nodeaevor.stage13.enabled'=>true]);$owner=User::factory()->create(['root_admin'=>true,'use_totp'=>true]);$target=User::factory()->create();$other=User::factory()->create();
  DB::table('nodeaevor_ownership')->where('id',1)->update(['state'=>'claimed','owner_id'=>$owner->id]);
  $c=app(Communications::class);$feed=app(NoticeFeed::class);$doc=['topic'=>'general','title'=>'Fixture announcement','body'=>'Plain fixture','scope'=>'user','target'=>$target->id,'severity'=>'info','starts'=>time()-30,'expires'=>time()+3600,'pinned'=>true,'required_ack'=>true,'link'=>null];
  $a=$c->save($owner->id,null,0,$doc,'publish');$this->assertSame(1,$feed->list($target->id,'all',1)['unread']);$this->assertSame(0,$feed->list($other->id,'all',1)['unread']);
  $feed->change($target->id,'a:'.$a,1,'ack');$feed->change($target->id,'a:'.$a,1,'ack');$this->assertSame(1,DB::table(Communications::R)->where('notice','a:'.$a)->count());$this->assertSame(0,$feed->list($target->id,'all',1)['unread']);
  $route=['name'=>'fixture','channel'=>'discord','category'=>'announcement','event_kind'=>'all','severity'=>'info','scope'=>'user','target'=>$target->id,'enabled'=>true,'url'=>'https://discord.com/api/webhooks/123456789012345678/'.str_repeat('x',40)];$c->route($owner->id,null,0,$route);$stored=DB::table(Communications::D)->where('name','fixture')->first();$this->assertNotSame($route['url'],$stored->secret);$this->assertSame($route['url'],Crypt::decryptString($stored->secret));
  $c->publishDue();$c->publishDue();$key='announcement:'.$a.':1';$this->assertSame(1,DB::table(Communications::O)->where('event_key',$key)->count());$delivery=DB::table(Communications::O)->where('event_key',$key)->first();
  // New revision invalidates exact-revision acknowledgements and queued delivery. No actual provider call is possible.
  $doc['title']='Revised';$c->save($owner->id,$a,1,$doc,'publish');$this->assertSame(1,$feed->list($target->id,'all',1)['unread']);
  try{$feed->change($target->id,'a:'.$a,1,'ack');$this->fail('Stale revision accepted');}catch(HttpException $e){$this->assertSame(404,$e->getStatusCode());}
  app(DeliveryWorker::class)->deliver($delivery->id);$this->assertSame('cancelled',DB::table(Communications::O)->where('id',$delivery->id)->value('state'));
  $c->save($owner->id,$a,2,[],'retract');$this->assertSame(0,$feed->list($target->id,'all',1)['unread']);
 }
}
