<?php

namespace Pterodactyl\Tests\Integration\NodeAevor;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Group;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Pterodactyl\Exceptions\DisplayException;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Services\Users\UserDeletionService;
use Pterodactyl\Services\Users\UserCreationService;
use Pterodactyl\Services\Users\UserUpdateService;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

class OwnershipTest extends IntegrationTestCase
{
    use DatabaseTransactions;

    private function refused(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected operation to be refused.');
        } catch (DisplayException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testExistingSelectionAndProtectedTransfer(): void
    {
        $service = app(OwnershipService::class);
        $customer = User::factory()->create(['root_admin' => false]);
        $admin = User::factory()->create(['root_admin' => true]);
        $second = User::factory()->create(['root_admin' => true]);
        $this->refused(fn () => $service->issueFreshClaim(true));
        $this->refused(fn () => $service->selectExisting($customer->id, true));
        $this->refused(fn () => $service->selectExisting($admin->id, false));
        $service->selectExisting($admin->id, true);
        $this->assertSame($admin->id, (int) DB::table('nodeaevor_ownership')->value('owner_id'));
        $this->assertTrue($second->fresh()->root_admin);
        $this->assertFalse($customer->fresh()->root_admin);
        $this->refused(fn () => $service->selectExisting($second->id, true));
        $this->refused(fn () => app(UserDeletionService::class)->handle($admin));
        $this->refused(fn () => $admin->delete());
        $this->refused(fn () => app(UserUpdateService::class)->setUserLevel(User::USER_LEVEL_ADMIN)->handle($admin, ['root_admin' => false]));
        $this->refused(fn () => app(UserUpdateService::class)->setUserLevel(User::USER_LEVEL_ADMIN)->handle($admin, ['password' => 'Unauthorized-Password!']));
        $this->refused(fn () => $admin->fresh()->forceFill(['root_admin' => false])->save());
        $this->assertTrue($admin->fresh()->root_admin);
        $this->refused(fn () => $service->transfer($second->id, $admin->id, true));
        $this->refused(fn () => $service->transfer($admin->id, $customer->id, true));
        $service->transfer($admin->id, $second->id, true);
        $this->assertSame($second->id, (int) DB::table('nodeaevor_ownership')->value('owner_id'));
        $this->assertEquals(['legacy_select', 'local_transfer'], DB::table('nodeaevor_owner_events')->orderBy('revision')->pluck('action')->all());
        $this->assertNull(DB::table('nodeaevor_ownership')->value('claim_hash'));
        $this->assertTrue($admin->fresh()->root_admin);
        $this->refused(fn () => $second->delete());
    }

    #[Group('fresh-ownership')]
    public function testFreshClaimOnlyOnEmptyFixture(): void
    {
        // Dedicated fresh-schema CI invocation runs this class before legacy fixture tests.
        // Existing integration suites may leave accounts in the shared fixture; never delete them.
        if (DB::table('users')->exists() || DB::table('activity_logs')->exists() || DB::table('nodes')->exists()) {
            $this->markTestSkipped('Fresh setup requires the separate clean-schema fixture invocation.');
        }
        $service = app(OwnershipService::class);
        $this->refused(fn () => $service->issueFreshClaim(false));
        $token = $service->issueFreshClaim(true);
        $this->assertSame(hash('sha256', $token), DB::table('nodeaevor_ownership')->value('claim_hash'));
        $this->refused(fn () => $service->issueFreshClaim(true));
        $this->refused(fn () => app(UserCreationService::class)->handle(['email'=>'legacy@example.test','username'=>'legacyfixture','name_first'=>'Legacy','name_last'=>'Fixture','password'=>'Synthetic-Owner-Password!','root_admin'=>true]));
        $this->assertSame(0, User::query()->count());
        $identity = ['email' => 'owner@example.test', 'username' => 'fixtureowner', 'name_first' => 'Fixture', 'name_last' => 'Owner'];
        for ($i = 0; $i < 5; $i++) {
            $this->refused(fn () => $service->claim(str_repeat('a', 64), $identity, 'Synthetic-Owner-Password!'));
        }
        $this->assertEquals(5, DB::table('nodeaevor_ownership')->value('claim_attempts'));
        $this->refused(fn () => $service->claim($token, $identity, 'Synthetic-Owner-Password!'));
        $token = $service->issueFreshClaim(true);
        DB::table('nodeaevor_ownership')->update(['claim_expires_at' => now()->subMinute()]);
        $this->refused(fn () => $service->claim($token, $identity, 'Synthetic-Owner-Password!'));
        $token = $service->issueFreshClaim(true);
        $owner = $service->claim($token, $identity, 'Synthetic-Owner-Password!');
        $this->assertTrue($owner->root_admin);
        $this->assertTrue(Hash::check('Synthetic-Owner-Password!', $owner->password));
        $this->assertSame($owner->id, (int) DB::table('nodeaevor_ownership')->value('owner_id'));
        $this->assertNull(DB::table('nodeaevor_ownership')->value('claim_hash'));
        $this->refused(fn () => $service->claim($token, $identity, 'Synthetic-Owner-Password!'));
        $this->assertEquals(1, DB::table('nodeaevor_owner_events')->count());
    }
}
