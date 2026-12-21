<?php
namespace Pterodactyl\Tests\Integration\NodeAevor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{Cache,DB,Http};
use Pterodactyl\Models\{Egg,EggVariable,User};
use Pterodactyl\Services\NodeAevor\Stage09\ReviewedTemplate;
use Pterodactyl\Services\NodeAevor\Stage16\{VersionPlans,PublisherTransport};
use Pterodactyl\Tests\Integration\IntegrationTestCase;
final class MinecraftPlansTest extends IntegrationTestCase {
    use DatabaseTransactions;
    public function testReviewIsScopedAndDoesNotMutateServer():void {
        config(['nodeaevor.stage16.enabled'=>true,'nodeaevor.stage16.user_agent'=>'NodeAevor test (https://example.test)','nodeaevor.stage09.egg_approval'=>false,'nodeaevor.stage09.correlated_install'=>false,'cache.default'=>'array']);
        Http::preventStrayRequests();$server=$this->createServerModel();$egg=$this->cloneEggAndVariables($server->egg);$egg->forceFill(['name'=>'Synthetic Vanilla','startup'=>'java -jar server.jar','docker_images'=>['Java 21'=>'ghcr.io/fixture/java:21']])->save();
        EggVariable::factory()->viewable()->editable()->create(['egg_id'=>$egg->id,'env_variable'=>'NA_FIXTURE_VERSION','default_value'=>'1.21.1']);$server->forceFill(['egg_id'=>$egg->id,'nest_id'=>$egg->nest_id,'image'=>'ghcr.io/fixture/java:21'])->save();$server=$server->fresh();$actor=$server->user;
        $service=new VersionPlans(new PublisherTransport());$this->assertFalse($service->capability($actor,$server)['eligible']);
        config(['nodeaevor.stage16.eggs'=>[$egg->id=>['enabled'=>true,'family'=>'vanilla','egg_digest'=>ReviewedTemplate::digest($egg->fresh()),'version_variable'=>'NA_FIXTURE_VERSION','java_images'=>[21=>'ghcr.io/fixture/java:21'],'java_requirements'=>[]]]]);
        $fixtures=json_decode(file_get_contents(base_path('tools/nodeaevor/fixtures/stage16/publisher-responses.json')),true,64,JSON_THROW_ON_ERROR);foreach($fixtures as $url=>$body)Cache::put('nodeaevor:stage16:'.hash('sha256',$url),['body'=>$body,'observed'=>time()],300);
        $service=new VersionPlans(new PublisherTransport());$before=$server->getRawOriginal();$this->assertTrue($service->capability($actor,$server)['eligible']);$this->assertFalse($service->capability(User::factory()->create(),$server)['eligible']);
        $input=['action'=>'version','family'=>'vanilla','game'=>'1.21.1','build'=>'1.21.1'];$draft=$service->build($actor,$server,$input);$this->assertSame('draft',$draft['state']);$this->assertSame($draft['id'],$service->build($actor,$server,$input)['id']);$approved=$service->approve($actor,$server,$draft['id'],$draft['digest']);$this->assertSame('reviewed',$approved['state']);$this->assertFalse($approved['dispatched']);$this->assertSame($before,$server->fresh()->getRawOriginal());$this->assertSame(0,DB::table('server_variables')->where('server_id',$server->id)->count());
        $server->forceFill(['name'=>'Changed after review'])->save();$this->expectException(\InvalidArgumentException::class);$service->approve($actor,$server->fresh(),$draft['id'],$draft['digest']);
    }
}
