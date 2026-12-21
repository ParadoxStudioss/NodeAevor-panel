<?php

namespace Pterodactyl\Tests\Integration\Http\Controllers\Base;

use Pterodactyl\Tests\Integration\IntegrationTestCase;

class BrandManifestControllerTest extends IntegrationTestCase
{
    public function testPublishedManifestIsPublicAndDoesNotIncludePrivateSettings(): void
    {
        config(['nodeaevor.brand.published' => [
            'version' => 1, 'name' => 'Aether Hosting', 'title' => 'Aether Control',
            'accent' => '#5484EA', 'favicon' => 'javascript:alert(1)', 'secret' => 'fixture-not-public',
        ]]);
        $this->app->forgetInstance('nodeaevor.brand.public');
        $response = $this->get('/nodeaevor.webmanifest');
        $response->assertOk()->assertJsonPath('name', 'Aether Control')->assertJsonPath('short_name', 'Aether Hosting')
            ->assertJsonPath('icons.0.src', '/nodeaevor/branding/mark-512.png');
        $response->assertDontSee('fixture-not-public')->assertDontSee('javascript:');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }
}
