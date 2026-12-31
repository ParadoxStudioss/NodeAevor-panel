<?php
namespace Pterodactyl\Tests\Integration\NodeAevor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Session\{ArraySessionHandler,Store};
use Pterodactyl\Http\Controllers\Admin\NodeMonitoringController;
use Pterodactyl\Models\{Node,Location,User};
use Pterodactyl\Services\NodeAevor\{OwnershipService,SessionRegistry};
use Pterodactyl\Services\NodeAevor\Permissions\{RoleStore,ScopedPermissionEvaluator};
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** Requires disposable migrated Laravel/MySQL fixture; never run against customer infrastructure. */
final class NodeWorkspaceTest extends IntegrationTestCase {
 use DatabaseTransactions;

 public function testMonitoringUsesCurrentWebAdministratorStatus(): void
 {
     config(['nodeaevor.stage11.enabled' => true, 'nodeaevor.sessions.enabled' => false, 'pterodactyl.auth.2fa_required' => 0]);
     $admin = User::factory()->create(['root_admin' => true, 'use_totp' => false]);
     $this->actingAs($admin)->get('/staff/monitoring')->assertOk();
 }

 public function testMonitoringRejectsBearer(): void
 {
     config(['nodeaevor.stage11.enabled' => true, 'nodeaevor.sessions.enabled' => false, 'pterodactyl.auth.2fa_required' => 0]);
     $admin = User::factory()->create(['root_admin' => true, 'use_totp' => false]);
     $this->actingAs($admin)->withHeader('Authorization', 'Bearer invalid')->get('/staff/monitoring')->assertForbidden();
 }

 public function testMonitoringRejectsDemotion(): void
 {
     config(['nodeaevor.stage11.enabled' => true, 'nodeaevor.sessions.enabled' => false, 'pterodactyl.auth.2fa_required' => 0]);
     $admin = User::factory()->create(['root_admin' => true, 'use_totp' => false]);
     User::query()->whereKey($admin->id)->update(['root_admin' => false]);
     $this->actingAs($admin)->get('/staff/monitoring')->assertForbidden();
 }

 public function testMonitoringRejectsOrdinary(): void
 {
     config(['nodeaevor.stage11.enabled' => true, 'nodeaevor.sessions.enabled' => false, 'pterodactyl.auth.2fa_required' => 0]);
     $admin = User::factory()->create(['root_admin' => false, 'use_totp' => false]);
     $this->actingAs($admin)->get('/staff/monitoring')->assertForbidden();
 }

 public function testMonitoringRejectsMissingSession(): void
 {
     config(['nodeaevor.stage11.enabled' => true, 'nodeaevor.sessions.enabled' => false, 'pterodactyl.auth.2fa_required' => 0]);
     $admin = User::factory()->create(['root_admin' => true, 'use_totp' => false]);
     config(['nodeaevor.sessions.enabled' => true]);
     $this->actingAs($admin)->getJson('/staff/monitoring')->assertUnauthorized();
 }

 public function testFullScopedFleetComparisonAndRevocation():void {
  config(['nodeaevor.stage11.enabled'=>true,'nodeaevor.sessions.enabled'=>true,'nodeaevor.roles.inspection_enabled'=>true]);
  $owner=User::factory()->create(['root_admin'=>true,'use_totp'=>true]);$staff=User::factory()->create(['root_admin'=>false,'use_totp'=>true]);app(OwnershipService::class)->selectExisting($owner->id,true);
  $visible=Location::factory()->create();$hidden=Location::factory()->create();$nodes=Node::factory()->count(26)->for($visible)->create();$other=Node::factory()->for($hidden)->create(['name'=>'HiddenFixtureNode']);
  $roles=app(RoleStore::class);$sessions=app(SessionRegistry::class);$policy=app(ScopedPermissionEvaluator::class);
  $role=$roles->save($owner->id,null,0,'Stage12 fixture','','#5484ea',[['action'=>'nodes.metrics.read','scope'=>['location_id'=>(int)$visible->id],'expires_at'=>null,'delegable'=>false]]);$roles->member($owner->id,$role,1,$staff->id,true,null);
  $r=Request::create('/staff/monitoring','GET',['compare'=>[$nodes[0]->id,$other->id]]);$session=new Store('fixture',new ArraySessionHandler(120));$session->start();$r->setLaravelSession($session);$r->setUserResolver(fn()=>$staff);$this->actingAs($staff);$sessions->register($r,$staff);
  $controller=app(NodeMonitoringController::class);$response=$controller->index($r,$roles,$sessions,$policy);$html=$response->getContent();$this->assertStringNotContainsString('HiddenFixtureNode',$html);$this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));$this->assertStringContainsString('private',$response->headers->get('Cache-Control'));
  $data=$response->getOriginalContent()->getData();$this->assertSame(26,$data['fleet']['nodes']);$this->assertCount(25,$data['items']);$this->assertCount(1,$data['compare']);$this->assertEquals($nodes[0]->id,$data['compare'][0]['id']);
  $detail=Request::create('/staff/monitoring/'.$nodes[0]->id,'GET',['hours'=>6]);$detail->setLaravelSession($session);$detail->setUserResolver(fn()=>$staff);$d=$controller->detail($detail,$roles,$sessions,$policy,$nodes[0]->id)->getOriginalContent()->getData();$this->assertNull($d['ports']);$this->assertCount(6,$d['charts']['cpu']);$this->assertNull($d['charts']['cpu'][0]['v']);
  try{$controller->detail($detail,$roles,$sessions,$policy,$other->id);$this->fail('Out-of-scope detail accepted');}catch(ModelNotFoundException){$this->addToAssertionCount(1);}
  $roles->member($owner->id,$role,2,$staff->id,false,null);$again=$controller->index($r,$roles,$sessions,$policy)->getOriginalContent()->getData();$this->assertSame(0,$again['fleet']['nodes']);$this->assertSame([],$again['compare']);
 }
}
