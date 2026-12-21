<?php
namespace Pterodactyl\Tests\Integration\NodeAevor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Crypt};
use Pterodactyl\Models\{Node,Location,User};
use Pterodactyl\Services\NodeAevor\Stage11\Monitor;
use Pterodactyl\Services\NodeAevor\Stage15\{PublicStatus,Subscriptions,SubscriptionPolicy};
use Pterodactyl\Tests\Integration\IntegrationTestCase;

/** Synthetic migrated MySQL fixtures only. No live mail, provider or daemon access. */
final class PublicStatusTest extends IntegrationTestCase {
 use DatabaseTransactions;
 private function fixture():array {
  config(['nodeaevor.stage15.enabled'=>true,'nodeaevor.stage11.enabled'=>true,'cache.default'=>'array']);
  $owner=User::factory()->create(['root_admin'=>true,'use_totp'=>true]);DB::table('nodeaevor_ownership')->where('id',1)->update(['state'=>'claimed','owner_id'=>$owner->id]);
  $node=Node::factory()->for(Location::factory())->create(['name'=>'PRIVATE_NODE_SENTINEL']);$hidden=Node::factory()->for(Location::factory())->create(['name'=>'PRIVATE_HIDDEN_SENTINEL']);
  $doc=['enabled'=>true,'title'=>'Public Fixture','subscriptions'=>true,'groups'=>[['alias'=>'region-a','label'=>'Region A']],'services'=>[['alias'=>'public-a','label'=>'Service A','group'=>'region-a','node'=>$node->id]]];return [$owner,$node,$hidden,$doc];
 }
 public function testPublicationRedactionRevisionAndUnpublish():void {
  [$owner,$node,$hidden,$doc]=$this->fixture();$s=app(PublicStatus::class);$s->change($owner->id,0,'draft',$doc);$this->assertNull($s->read(time()));$s->change($owner->id,1,'publish',$doc);$this->assertNull($s->read(time()));
  $now=time();foreach([$node,$hidden] as $n)DB::table('nodeaevor_node_health')->insert(['node_id'=>$n->id,'observed_at'=>$now,'next_poll'=>$now+60,'health'=>'reachable','outcome'=>'ok','failures'=>0,'successes'=>2,'slow'=>0,'binding'=>Monitor::binding($n),'inventory'=>'{"private":"PRIVATE_PAYLOAD_SENTINEL"}']);
  $s->tick();$read=$s->read(time());$this->assertSame('public-a',$read['services'][0]['alias']);$this->assertSame('operational',$read['services'][0]['state']);$this->assertCount(1,$read['services']);$this->assertNull($read['services'][0]['periods'][30]['availability']);
  $r=$this->get('/status/api/v1');$r->assertOk()->assertJsonPath('services.0.alias','public-a');$this->assertFalse($r->headers->has('Set-Cookie'));$this->assertStringNotContainsString('PRIVATE_',$r->getContent());$this->assertArrayNotHasKey('node',$r->json('services.0'));
  $this->get('/status')->assertOk()->assertSee('Public Fixture')->assertDontSee('PRIVATE_NODE_SENTINEL')->assertDontSee('PRIVATE_HIDDEN_SENTINEL');$this->get('/status/api/v1/services/private-hidden')->assertNotFound();
  $doc['title']='New draft';$s->change($owner->id,2,'draft',$doc);$this->assertSame('Public Fixture',$s->read(time())['title']);
  $s->change($owner->id,3,'publish',$doc);$this->assertNull($s->read(time()));$s->tick();$this->assertSame('New draft',$s->read(time())['title']);$s->change($owner->id,4,'unpublish',null);$this->assertNull($s->read(time()));$this->get('/status/api/v1')->assertStatus(503)->assertDontSee('New draft');
 }
 public function testConsentAndUnsubscribeWithoutMail():void {
  [$owner,$node,$hidden,$doc]=$this->fixture();config(['nodeaevor.stage15.email'=>true,'nodeaevor.stage15.public_url'=>'https://status.example.com','mail.default'=>'smtp','mail.mailers.smtp.transport'=>'smtp']);app(PublicStatus::class)->change($owner->id,0,'publish',$doc);$s=app(Subscriptions::class);
  $s->request('fixture@example.com');$s->request('fixture@example.com');$row=DB::table(Subscriptions::TABLE)->sole();$this->assertSame('pending',$row->state);$this->assertNotSame('fixture@example.com',$row->address);$this->assertSame('fixture@example.com',Crypt::decryptString($row->address));
  $s->confirm($row->id.'.'.str_repeat('0',64));$this->assertSame('pending',DB::table(Subscriptions::TABLE)->value('state'));$code=$row->id.'.'.Crypt::decryptString($row->confirmation);$s->confirm($code);$s->confirm($code);$this->assertSame('confirmed',DB::table(Subscriptions::TABLE)->value('state'));$this->assertNull(DB::table(Subscriptions::TABLE)->value('confirmation'));
  $s->unsubscribe($row->id.'.'.SubscriptionPolicy::digest($row->id,(string)config('app.key'),'unsubscribe'));$this->assertSame(0,DB::table(Subscriptions::TABLE)->count());
 }
}
