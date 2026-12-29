<?php

namespace Pterodactyl\Tests\Integration\NodeAevor;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Pterodactyl\Events\User\PasswordChanged;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\AccountPolicy;
use Pterodactyl\Services\NodeAevor\LoginChallenge;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\TrustedDevices;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

final class AccountSecurityTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private function browser(array $cookies = []): Request
    {
        $request = Request::create('https://panel.example.test/account/sessions', 'GET', [], $cookies);
        $session = new Store('fixture', new ArraySessionHandler(120));
        $session->start(); $request->setLaravelSession($session);
        return $request;
    }

    public function testPolicyAndEnrollmentStamp(): void
    {
        config(['nodeaevor.account.password_minimum'=>16,'nodeaevor.account.staff_mfa'=>true,'pterodactyl.auth.2fa_required'=>0]);
        $customer=User::factory()->create(['use_totp'=>false]);
        $admin=User::factory()->create(['root_admin'=>true,'use_totp'=>false]);
        $this->assertSame(16,AccountPolicy::passwordMinimum());
        $this->assertTrue(AccountPolicy::requiresMfa($admin));
        $this->assertFalse(AccountPolicy::requiresMfa($customer));
        $stamp=LoginChallenge::stamp($customer);
        $customer->forceFill(['totp_secret'=>encrypt('fixture-pending')])->saveOrFail();
        $this->assertSame($stamp,LoginChallenge::stamp($customer));
        $customer->forceFill(['use_totp'=>true])->saveOrFail();
        $this->assertNotSame($stamp,LoginChallenge::stamp($customer));
    }

    public function testRecognizedBrowserDoesNotCreateSessionAndCanBeRevoked(): void
    {
        config(['nodeaevor.sessions.enabled'=>true,'nodeaevor.account.trusted_devices'=>true,'session.secure'=>true]);
        $sessions=app(SessionRegistry::class); $devices=app(TrustedDevices::class);
        $user=User::factory()->create(['use_totp'=>true]); $other=User::factory()->create(['use_totp'=>true]);
        $a=$this->browser(); $sessions->register($a,$user);
        $devices->enroll($a,$user,'password');
        $cookie=Cookie::queued(TrustedDevices::COOKIE);
        $this->assertNotNull($cookie); $this->assertTrue($cookie->isSecure()); $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict',$cookie->getSameSite()); $this->assertNull($cookie->getDomain());
        $b=$this->browser([TrustedDevices::COOKIE=>$cookie->getValue()]);
        $this->assertNotNull($row=$devices->recognize($b,$user));
        $this->assertNotSame($row->secret_hash,$cookie->getValue());
        $this->assertNull($devices->recognize($b,$other));
        $this->assertNull($sessions->current($b,$user),'Recognition must never enroll an authenticated session.');
        $this->assertCount(1,$devices->list($a,$user));
        $this->assertStringNotContainsString($row->secret_hash,json_encode($devices->list($a,$user)));
        $devices->revoke($a,$user,$row->id,'password');
        $this->assertNull($devices->recognize($b,$user));
        $this->assertSame([], $devices->list($a,$user));
    }

    public function testDeviceControlsReflectPolicyAndStaleSessionsCannotEnroll(): void
    {
        config(['nodeaevor.sessions.enabled' => true, 'nodeaevor.account.trusted_devices' => false, 'session.secure' => true]);
        $sessions = app(SessionRegistry::class);
        $devices = app(TrustedDevices::class);
        $user = User::factory()->create(['use_totp' => true]);
        $browser = $this->browser();
        $sessions->register($browser, $user);
        $this->assertSame(['state' => 'disabled'], $devices->managementStatus($browser, $user));
        config(['nodeaevor.account.trusted_devices' => true]);
        $this->assertSame('secure_connection_required', $devices->managementStatus(Request::create('http://panel.example.test'), $user)['state']);
        config(['session.secure' => false]);
        $this->assertSame('secure_connection_required', $devices->managementStatus($browser, $user)['state']);
        config(['session.secure' => true]);
        $other = User::factory()->create(['use_totp' => false]);
        $this->assertSame('mfa_required', $devices->managementStatus($browser, $other)['state']);
        $this->assertSame('sign_in_required', $devices->managementStatus($this->browser(), $user)['state']);
        $ready = $devices->managementStatus($browser, $user);
        $this->assertSame('ready', $ready['state']);
        $this->assertGreaterThan(0, $ready['remaining_seconds']);
        $this->assertLessThanOrEqual(600, $ready['remaining_seconds']);
        $this->assertSame([], $devices->list($browser, $user));

        foreach (['wrong-password', 'password'] as $attempt) {
            if ($attempt === 'password') {
                DB::table('nodeaevor_sessions')->where('user_id', $user->id)->update(['authenticated_at' => time() - 600]);
                $this->assertNotNull($sessions->current($browser, $user));
                $this->assertSame(['state' => 'sign_in_required'], $devices->managementStatus($browser, $user));
            }
            try {
                $devices->enroll($browser, $user, $attempt);
                $this->fail('Enrollment requires recent authentication and the correct password.');
            } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
            $this->assertSame([], $devices->list($browser, $user));
        }
    }

    public function testSessionResponseOnlyAdvertisesDeviceActionsToAuthenticatedBrowsers(): void
    {
        config(['nodeaevor.sessions.enabled' => true, 'nodeaevor.account.trusted_devices' => true, 'session.secure' => true]);
        $sessions = app(SessionRegistry::class);
        $controller = app(\Pterodactyl\Http\Controllers\Api\Client\SessionController::class);
        $user = User::factory()->create(['use_totp' => true]);
        $request = $this->browser();
        $request->setUserResolver(fn () => $user);
        $sessions->register($request, $user);
        $this->actingAs($user, 'web');
        $user->withAccessToken(new \Laravel\Sanctum\TransientToken());
        $response = $controller->index($request, $sessions);
        $this->assertTrue($response['devices_enabled']);
        $this->assertSame('ready', $response['device_management']['state']);
        $this->assertSame([], $response['devices']);
        $this->assertSame(604800, $response['sessions'][0]['expires_at'] - $response['sessions'][0]['authenticated_at']);

        $user->withAccessToken(\Pterodactyl\Models\ApiKey::factory()->create(['user_id' => $user->id]));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException::class);
        $controller->index($request, $sessions);
    }

    public function testLocalRecoveryKeepsOwnerIdentityAndInvalidatesCredentials(): void
    {
        Event::fake([PasswordChanged::class]);
        config(['nodeaevor.sessions.enabled'=>true]);
        $owners=app(OwnershipService::class); $sessions=app(SessionRegistry::class);
        $owner=User::factory()->create(['root_admin'=>true,'use_totp'=>true,'totp_secret'=>encrypt('fixture')]);
        $other=User::factory()->create(['root_admin'=>true]);
        $owners->selectExisting($owner->id,true);
        $ownerKey=\Pterodactyl\Models\ApiKey::factory()->create(['user_id'=>$owner->id]);
        $otherKey=\Pterodactyl\Models\ApiKey::factory()->create(['user_id'=>$other->id]);
        DB::table('recovery_tokens')->insert(['user_id'=>$owner->id,'token'=>Hash::make('fixture-recovery'),'created_at'=>now()]);
        $rev=(int)DB::table('nodeaevor_ownership')->value('revision');
        $a=$this->browser(); $b=$this->browser(); $sessions->register($a,$owner); $sessions->register($b,$other);
        try { $owners->recover($owner->id,$rev+1,'Fixture-Owner-New-Password!',true); $this->fail('Stale recovery accepted.'); } catch (DisplayException) { $this->addToAssertionCount(1); }
        $this->assertNotNull($sessions->current($a,$owner));
        $owners->recover($owner->id,$rev,'Fixture-Owner-New-Password!',true);
        $fresh=$owner->fresh();
        $this->assertTrue(Hash::check('Fixture-Owner-New-Password!',$fresh->password));
        $this->assertTrue($fresh->root_admin); $this->assertFalse($fresh->use_totp);
        $this->assertNull($fresh->totp_secret); $this->assertSame($owner->uuid,$fresh->uuid);
        $this->assertSame($owner->id,(int)DB::table('nodeaevor_ownership')->value('owner_id'));
        $this->assertSame($rev+1,(int)DB::table('nodeaevor_ownership')->value('revision'));
        $this->assertSame('local_recovery',DB::table('nodeaevor_owner_events')->orderByDesc('revision')->value('action'));
        $this->assertNull($sessions->current($a,$fresh)); $this->assertNotNull($sessions->current($b,$other));
        $this->assertFalse(\Pterodactyl\Models\ApiKey::query()->whereKey($ownerKey->id)->exists());
        $this->assertTrue(\Pterodactyl\Models\ApiKey::query()->whereKey($otherKey->id)->exists());
        $this->assertSame(0,$fresh->recoveryTokens()->count());
        Event::assertDispatched(PasswordChanged::class);
    }
}
