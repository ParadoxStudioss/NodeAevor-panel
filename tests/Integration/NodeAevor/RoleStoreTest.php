<?php

namespace Pterodactyl\Tests\Integration\NodeAevor;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\Permissions\RoleAudit;
use Pterodactyl\Services\NodeAevor\Permissions\StaffCredentialStore;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class RoleStoreTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private function denied(callable $fn, string $type=AccessDeniedHttpException::class): void
    {
        try { $fn(); $this->fail('Expected operation refusal.'); }
        catch (\Exception $e) { $this->assertInstanceOf($type,$e); }
    }

    public function testPersistentScopedRolesRevisionAndCredentials(): void
    {
        config(['nodeaevor.roles.inspection_enabled'=>true]);
        $owner=User::factory()->create(['root_admin'=>true,'use_totp'=>true]);
        $admin=User::factory()->create(['root_admin'=>true,'use_totp'=>true]);
        $staff=User::factory()->create(['use_totp'=>true]); $customer=User::factory()->create();
        app(OwnershipService::class)->selectExisting($owner->id,true);
        $server=$this->createServerModel(); $other=$this->createServerModel();
        $roles=app(RoleStore::class); $tokens=app(StaffCredentialStore::class);
        $grants=[['action'=>'servers.read','scope'=>['node_id'=>$server->node_id],'expires_at'=>null,'delegable'=>false],['action'=>'api_tokens.create','scope'=>['global'=>true],'expires_at'=>null,'delegable'=>false]];
        $this->denied(fn()=>$roles->save($admin->id,null,0,'Unauthorized','','#ffffff',$grants));
        $id=$roles->save($owner->id,null,0,'Read fixture','','#5484ea',$grants);
        $this->denied(fn()=>$roles->member($owner->id,$id,1,$customer->id,true,null));
        $this->denied(fn()=>$roles->member($owner->id,$id,1,$admin->id,true,null));
        $roles->member($owner->id,$id,1,$staff->id,true,time()+3600);
        $this->denied(fn()=>$roles->save($owner->id,$id,1,'Stale','','#ffffff',$grants),ConflictHttpException::class);
        $target=['server_id'=>$server->id,'node_id'=>$server->node_id,'location_id'=>$server->node->location_id];
        $this->assertTrue($roles->decide($staff,'servers.read',$target)['allowed']);
        $this->assertFalse($roles->decide($staff,'servers.delete',$target)['allowed']);
        $this->assertFalse($roles->decide($staff,'servers.read',['server_id'=>$other->id,'node_id'=>$other->node_id])['allowed']);
        $this->assertFalse($roles->decide($admin,'servers.read',$target)['allowed']);
        $this->assertFalse($staff->fresh()->root_admin);
        $this->denied(fn()=>$tokens->issue($staff,$other->id,5,null));
        $credential=$tokens->issue($staff,$server->id,5,'127.0.0.1');
        $this->assertSame(hash('sha256',$credential['token']),DB::table('nodeaevor_staff_credentials')->where('id',$credential['id'])->value('secret_hash'));
        $this->assertStringNotContainsString($credential['token'],json_encode($tokens->list($staff)));
        $this->assertNotNull($tokens->inspect($credential['token'],$server->id,'127.0.0.1'));
        $this->assertNull($tokens->inspect($credential['token'],$server->id,'127.0.0.2'));
        $this->assertNull($tokens->inspect($credential['token'],$other->id,'127.0.0.1'));
        $tokens->revoke($customer,$credential['id']);
        $this->assertNotNull($tokens->inspect($credential['token'],$server->id,'127.0.0.1'));
        $tokens->revoke($staff,$credential['id']);
        $this->assertEquals(['account.credential.revoked','account.credential.issued'],array_column(\Pterodactyl\Services\NodeAevor\SecurityEventLog::history($staff->id),'kind'));
        $this->assertNull($tokens->inspect($credential['token'],$server->id,'127.0.0.1'));
        $credential=$tokens->issue($staff,$server->id,5,null);
        $roles->member($owner->id,$id,2,$staff->id,false,null);
        $this->assertNull($tokens->inspect($credential['token'],$server->id,'127.0.0.1'));
        $this->assertFalse($roles->decide($staff,'servers.read',$target)['allowed']);
        $clone=$roles->clone($owner->id,$id,3,'Cloned fixture');
        $this->assertNotSame($id,$clone);
        $this->assertFalse(DB::table('nodeaevor_role_memberships')->where('role_id',$clone)->exists());
        $roles->delete($owner->id,$clone,1);
        $last=str_repeat('0',64);
        foreach(DB::table('nodeaevor_role_events')->orderBy('id')->get() as $row) {
            $this->assertSame($last,$row->previous_digest);
            $this->assertSame($row->digest,RoleAudit::digest((array)$row,(string)config('app.key')));
            $last=$row->digest;
        }
    }
}
