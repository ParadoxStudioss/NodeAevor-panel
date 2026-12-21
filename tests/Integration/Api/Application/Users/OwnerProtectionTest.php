<?php

namespace Pterodactyl\Tests\Integration\Api\Application\Users;

use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Tests\Integration\Api\Application\ApplicationApiIntegrationTestCase;

final class OwnerProtectionTest extends ApplicationApiIntegrationTestCase
{
    private function designatedOwner(): User
    {
        $owner = User::factory()->create(['root_admin' => true]);
        app(OwnershipService::class)->selectExisting($owner->id, true);
        return $owner;
    }

    public function testLegacyApplicationKeyCannotDeleteOwner(): void
    {
        $owner = $this->designatedOwner();
        $this->deleteJson('/api/application/users/' . $owner->id)
            ->assertBadRequest()
            ->assertJsonPath('errors.0.detail', 'The designated Owner is protected. Use the local ownership procedure.');
    }

    public function testLegacyApplicationKeyCannotTakeOverOwner(): void
    {
        // The upstream exception renderer rolls back the outer fixture transaction.
        // Each refused HTTP request must therefore have its own independent test.
        $owner = $this->designatedOwner();
        $this->patchJson('/api/application/users/' . $owner->id, [
            'email' => 'changed@example.test', 'username' => $owner->username,
            'first_name' => $owner->name_first, 'last_name' => $owner->name_last,
            'root_admin' => false, 'password' => 'Unauthorized-Password!',
        ])->assertBadRequest()
            ->assertJsonPath('errors.0.detail', 'The designated Owner is protected. Use the local ownership procedure.');
    }
}
