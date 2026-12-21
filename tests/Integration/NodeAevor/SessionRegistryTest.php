<?php

namespace Pterodactyl\Tests\Integration\NodeAevor;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class SessionRegistryTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private function browser(): Request
    {
        $request=Request::create('/account/sessions','GET');
        $session=new Store('fixture',new ArraySessionHandler(120));
        $session->start(); $request->setLaravelSession($session);
        return $request;
    }

    public function testSessionBindingsRevocationAndCredentialChanges(): void
    {
        config(['nodeaevor.sessions.enabled'=>true]);
        $service=app(SessionRegistry::class);
        $user=User::factory()->create(); $other=User::factory()->create();
        $a=$this->browser(); $b=$this->browser(); $c=$this->browser();
        $service->register($a,$user); $service->register($b,$user); $service->register($c,$other);
        $this->assertNotNull($service->current($a,$user));
        $this->assertNull($service->current($a,$other));
        $this->assertNull($service->current($this->browser(),$user));
        $this->assertCount(2,$service->list($a,$user));
        $row=$service->current($b,$user);
        $this->assertNotSame($b->session()->getId(),$row->binding);
        $this->assertStringNotContainsString($row->binding,json_encode($service->list($a,$user)));
        $this->assertStringNotContainsString($row->credential_stamp,json_encode($service->list($a,$user)));
        try { $service->revokeOther($a,$user,$row->id,'incorrect'); $this->fail('Invalid step-up accepted.'); }
        catch (AccessDeniedHttpException) { $this->addToAssertionCount(1); }
        $service->revokeOther($a,$user,$service->current($c,$other)->id,'password');
        $this->assertNotNull($service->current($c,$other));
        $service->revokeOther($a,$user,$row->id,'password');
        $this->assertNull($service->current($b,$user));
        $this->assertNotNull($service->current($a,$user));
        $user->forceFill(['password'=>bcrypt('new-password')])->saveOrFail();
        $this->assertNull($service->current($a,$user->fresh()));
        $this->assertNotNull($service->current($c,$other));
        $service->revokeCurrent($c,$other);
        $this->assertNull($service->current($c,$other));
        $history=\Pterodactyl\Services\NodeAevor\SecurityEventLog::history($user->id);
        $this->assertCount(3,$history);
        $this->assertSame('account.session.revoked',$history[0]->kind);
        $this->assertStringNotContainsString($row->binding,json_encode($history));
    }

    public function testDisabledModeDoesNotRegisterOrRequireNewSessions(): void
    {
        config(['nodeaevor.sessions.enabled'=>false]);
        $service=app(SessionRegistry::class); $user=User::factory()->create();
        $service->register($this->browser(),$user);
        $this->assertFalse($service->enabled());
        $this->assertFalse(DB::table('nodeaevor_sessions')->where('user_id',$user->id)->exists());
    }
}
