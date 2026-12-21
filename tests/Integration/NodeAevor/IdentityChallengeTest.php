<?php

namespace Pterodactyl\Tests\Integration\NodeAevor;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Support\WebAuthn;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\{IdentityChallenges,LoginChallenge,PasskeyPolicy};
use Pterodactyl\Tests\Integration\IntegrationTestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class IdentityChallengeTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private function request(string $url = 'https://panel.example.test'): Request
    {
        $request=Request::create($url,'POST');
        $session=new Store('fixture',new ArraySessionHandler(120));
        $session->start(); $request->setLaravelSession($session);
        return $request;
    }

    private function configure(): void
    {
        config(['app.url'=>'https://panel.example.test','session.secure'=>true,'nodeaevor.sessions.enabled'=>true,'nodeaevor.account.passkeys'=>true]);
    }

    private function refused(callable $fn): void
    {
        try { $fn(); $this->fail('Invalid ceremony accepted.'); } catch (AccessDeniedHttpException) { $this->addToAssertionCount(1); }
    }

    public function testOneUseBoundAndEncryptedCeremony(): void
    {
        $this->configure();
        $service=app(IdentityChallenges::class); $request=$this->request(); $other=$this->request();
        $user=User::factory()->create(); $second=User::factory()->create();
        $token=$service->issue($request,'passkey-register',$user,['value'=>'fixture-sensitive']);
        $row=DB::table('nodeaevor_identity_challenges')->first();
        $this->assertSame(hash('sha256',$token),$row->id);
        $this->assertStringNotContainsString('fixture-sensitive',$row->payload);
        $this->refused(fn()=> $service->consume($other,'passkey-register',$token,$user));
        $this->refused(fn()=> $service->consume($request,'passkey-login',$token,$user));
        $this->refused(fn()=> $service->consume($request,'passkey-register',$token,$second));
        $this->assertSame(['value'=>'fixture-sensitive'],$service->consume($request,'passkey-register',$token,$user));
        $this->refused(fn()=> $service->consume($request,'passkey-register',$token,$user));
        $token=$service->issue($request,'passkey-register',$user,[]);
        DB::table('nodeaevor_identity_challenges')->where('id',hash('sha256',$token))->update(['expires_at'=>time()-1]);
        $this->refused(fn()=> $service->consume($request,'passkey-register',$token,$user));
        $token=$service->issue($request,'passkey-register',$user,[]);
        $user->forceFill(['password'=>bcrypt('changed')])->saveOrFail();
        $this->refused(fn()=> $service->consume($request,'passkey-register',$token,$user));
        $this->assertSame(0,DB::table('nodeaevor_identity_challenges')->count());
    }

    public function testLibraryOptionsAndLocalFactorPolicy(): void
    {
        $this->configure(); $request=$this->request();
        $this->assertFalse(PasskeyPolicy::enabled($this->request('https://other.example.test')));
        $this->assertFalse(PasskeyPolicy::enabled($this->request('http://panel.example.test')));
        PasskeyPolicy::requireEnabled($request);
        $this->assertFalse(\Laravel\Passkeys\Passkeys::shouldRegisterRoutes());
        $this->assertFalse(app('router')->getRoutes()->hasNamedRoute('passkey.login'));
        $user=User::factory()->create(['use_totp'=>true]);
        $options=app(GenerateRegistrationOptions::class)($user);
        $browser=WebAuthn::toBrowserArray($options);
        $this->assertSame('panel.example.test',$browser['rp']['id']);
        $this->assertSame('required',$browser['authenticatorSelection']['userVerification']);
        $verification=WebAuthn::toBrowserArray(app(GenerateVerificationOptions::class)());
        $this->assertSame('required',$verification['userVerification']);
        $this->assertNotSame($browser['challenge'],$verification['challenge']);
        $key=(object)['user_id'=>$user->id,'credential_stamp'=>LoginChallenge::stamp($user)];
        $this->assertTrue(PasskeyPolicy::eligible($user,$key));
        $user->use_totp=false;
        $this->assertFalse(PasskeyPolicy::eligible($user,$key));
    }
}
