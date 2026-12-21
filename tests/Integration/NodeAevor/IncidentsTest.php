<?php
namespace Pterodactyl\Tests\Integration\NodeAevor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\{Node,Location,User,Subuser};
use Pterodactyl\Services\NodeAevor\Stage11\Monitor;
use Pterodactyl\Services\NodeAevor\Stage13\{Communications,NoticeFeed};
use Pterodactyl\Services\NodeAevor\Stage14\Incidents;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

/** Synthetic two-node fixture; no real outbound provider calls. */
final class IncidentsTest extends IntegrationTestCase {
 use DatabaseTransactions;
 public function testOneIncidentCurrentBindingAndRecovery():void {
  config(['nodeaevor.stage11.enabled'=>true,'nodeaevor.stage13.enabled'=>true,'nodeaevor.stage14.enabled'=>true]);
  $node=Node::factory()->for(Location::factory())->create();$other=Node::factory()->for(Location::factory())->create();
  $server=$this->createServerModel(['node_id'=>$node->id]);$unrelated=$this->createServerModel(['node_id'=>$other->id]);$sub=User::factory()->create();Subuser::query()->create(['server_id'=>$server->id,'user_id'=>$sub->id,'permissions'=>['control.console']]);
  $service=app(Incidents::class);$feed=app(NoticeFeed::class);$c=app(Communications::class);$t=time()-300;
  $observe=function(int $at,string $outcome)use($node,$service){DB::transaction(function()use($node,$service,$at,$outcome){$n=Node::query()->lockForUpdate()->findOrFail($node->id);$service->observe($n,Monitor::binding($n),['outcome'=>$outcome,'latency'=>50],[],false,$at);});};
  $observe($t,'error');$this->assertSame(0,DB::table(Incidents::HISTORY)->where('node_id',$node->id)->count());
  $observe($t+60,'error');$observe($t+60,'error');$observe($t+120,'error');$incident=DB::table(Incidents::HISTORY)->where('node_id',$node->id)->where('metric','reachability')->sole();
  $event=DB::table(Communications::E)->where('event_key','incident:'.$incident->id.':'.$incident->revision)->sole();
  $this->assertTrue($c->eligibleEvent($event,$server->owner_id));$this->assertTrue($c->eligibleEvent($event,$sub->id));$this->assertFalse($c->eligibleEvent($event,$unrelated->owner_id));
  Subuser::query()->where('server_id',$server->id)->where('user_id',$sub->id)->delete();$this->assertFalse($c->eligibleEvent($event,$sub->id));
  // Model only the authoritative binding cutover; transfer transport has its own integration tests.
  DB::table('servers')->where('id',$server->id)->update(['node_id'=>$other->id]);$this->assertFalse($c->eligibleEvent($event,$server->owner_id));
  DB::table('servers')->where('id',$server->id)->update(['node_id'=>$node->id]);$this->assertTrue($c->eligibleEvent($event,$server->owner_id));
  $observe($t+180,'ok');$observe($t+240,'ok');$observe($t+240,'ok');$closed=DB::table(Incidents::HISTORY)->where('id',$incident->id)->sole();$this->assertSame('observed_recovery',$closed->resolution);$this->assertEquals($t+240,$closed->closed);
  $this->assertSame(1,DB::table(Incidents::EVENTS)->where('incident_id',$incident->id)->where('kind','recovery')->count());$this->assertFalse($c->eventCurrent($event));$this->assertSame(2,$feed->list($server->owner_id,'all',1)['unread']);$this->assertSame(0,$feed->list($unrelated->owner_id,'all',1)['unread']);
 }
}
