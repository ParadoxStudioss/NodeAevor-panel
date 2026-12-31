<?php
namespace Pterodactyl\Tests\Integration\NodeAevor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\{Node,Location};
use Pterodactyl\Services\NodeAevor\Stage11\{Monitor,NodeProbe,TelemetryPolicy};
use Pterodactyl\Services\NodeAevor\Stage12\AdminNodeMetrics;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

/** Run only against the disposable migrated Panel test database. */
final class NodeMonitoringTest extends IntegrationTestCase {
 use DatabaseTransactions;
 public function testPersistentIngestionDeduplicationAndBoundIdentity():void {
  config(['nodeaevor.stage11.enabled'=>true,'cache.default'=>'array']);
  $node=Node::factory()->for(Location::factory())->create();$now=time();
  $sample=TelemetryPolicy::sample(['version'=>1,'scope'=>'wings_os_view','boot'=>'01234567-0123-4567-89ab-0123456789ab','sampled_at'=>$now-60,'uptime_seconds'=>1000,'memory'=>['total_bytes'=>8000,'available_bytes'=>1000],'cpu'=>['cpu'=>['total'=>1000,'busy'=>400]]],$now);
  $probe=new class($sample) implements NodeProbe {public function __construct(public array $sample){}public int $calls=0;public function read(Node $node):array{$this->calls++;return ['outcome'=>'ok','latency'=>50.0,'mode'=>'fork','inventory'=>['version'=>'fixture'],'sample'=>$this->sample];}};
  $service=app(Monitor::class);$service->poll($node->id,$probe);$this->assertSame(1,$probe->calls);$this->assertSame(1,DB::table('nodeaevor_node_samples')->where('node_id',$node->id)->count());
  $service->poll($node->id,$probe);$this->assertSame(1,$probe->calls);
  // Simulate elapsed scheduler time without sleeping. A replayed daemon sample must not double-count.
  DB::table('nodeaevor_node_health')->where('node_id',$node->id)->update(['next_poll'=>$now-1,'observed_at'=>$now-10]);$service->poll($node->id,$probe);
  $this->assertSame(1,DB::table('nodeaevor_node_samples')->where('node_id',$node->id)->count());$this->assertSame(1,(int)DB::table('nodeaevor_node_rollups')->where('node_id',$node->id)->sum('samples'));
  $this->assertSame(1,(int)DB::table('nodeaevor_probe_windows')->where('node_id',$node->id)->count());
  // A new boot is accepted but never compared with the earlier boot's cumulative CPU counter.
  $probe->sample['boot']='11234567-0123-4567-89ab-0123456789ab';$probe->sample['sampled_at']=$now;$probe->sample['uptime_seconds']=1;
  DB::table('nodeaevor_node_health')->where('node_id',$node->id)->update(['next_poll'=>$now-1,'observed_at'=>$now-10]);$service->poll($node->id,$probe);
  $h=DB::table('nodeaevor_node_health')->where('node_id',$node->id)->first();$this->assertSame([],Monitor::decode($h->metrics)['cpu']);$this->assertSame(Monitor::binding($node),$h->binding);$this->assertSame(2,DB::table('nodeaevor_node_samples')->where('node_id',$node->id)->count());
 }

    public function testAdminViewRequiresBoundFreshComparableHostMeasurements(): void
    {
        config(['nodeaevor.stage11.enabled' => true, 'nodeaevor.stage11.shared_queue' => true]);
        $node = Node::factory()->for(Location::factory())->create(['scheme' => 'https']);
        $view = AdminNodeMetrics::for($node);
        self::assertSame('pending', $view['state']);
        self::assertTrue($view['can_sample']);
        self::assertTrue($view['shared_queue']);
        self::assertSame('wings_disabled', AdminNodeMetrics::for($node, 'disabled')['state']);

        $probe = new class implements NodeProbe {
            public function read(Node $node): array
            {
                return ['outcome' => 'ok', 'mode' => 'stock', 'latency' => 2, 'inventory' => [], 'sample' => null];
            }
        };
        app(Monitor::class)->poll($node->id, $probe);
        $row = DB::table('nodeaevor_node_health')->where('node_id', $node->id);
        self::assertSame('inventory_only', AdminNodeMetrics::for($node)['state']);
        self::assertSame('awaiting_probe', AdminNodeMetrics::for($node, 'nodeaevor.telemetry.v1')['state']);
        self::assertFalse(AdminNodeMetrics::for($node)['can_sample']);
        $now = time();
        $row->update([
            'mode' => 'fork',
            'sample' => json_encode(['sampled_at' => $now]),
            'metrics' => json_encode(['sampled_at' => $now, 'ratios' => [
                'memory' => ['used' => 0, 'total' => 100],
                'filesystem' => ['used' => 12, 'total' => 0],
            ]]),
        ]);
        self::assertSame(0, Monitor::expiresAt($now, ['sampled_at' => $now + 1], ['sampled_at' => $now + 1], $now));
        self::assertSame(0, Monitor::expiresAt($now, ['sampled_at' => $now], ['sampled_at' => $now - 1], $now));
        $view = AdminNodeMetrics::for($node);
        self::assertSame('no_cpu_delta', $view['state']);
        self::assertNull($view['cpu']);
        self::assertSame(0.0, $view['memory']);
        self::assertNull($view['filesystem']);
        self::assertGreaterThan(0, $view['expires_in']);
        self::assertNull(AdminNodeMetrics::for($node, 'disabled')['memory']);
        $row->update(['sample' => json_encode(['sampled_at' => $now - Monitor::stale()])]);
        self::assertSame('invalid_sample', AdminNodeMetrics::for($node)['state']);
        self::assertNull(AdminNodeMetrics::for($node)['memory']);
        $row->update(['observed_at' => $now - Monitor::stale()]);
        self::assertSame('overdue', AdminNodeMetrics::for($node)['state']);
        $node->daemonListen++;
        self::assertSame('reconfigured', AdminNodeMetrics::for($node)['state']);
        $node->scheme = 'http';
        self::assertSame('https_required', AdminNodeMetrics::for($node)['state']);
        config(['nodeaevor.stage11.enabled' => false]);
        self::assertSame('disabled', AdminNodeMetrics::for($node)['state']);
    }
}
