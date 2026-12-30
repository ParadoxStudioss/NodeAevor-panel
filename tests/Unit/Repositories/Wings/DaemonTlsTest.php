<?php

namespace Pterodactyl\Tests\Unit\Repositories\Wings;

use Pterodactyl\Models\Node;
use Pterodactyl\Tests\TestCase;
use Pterodactyl\Repositories\Wings\DaemonConfigurationRepository;

class DaemonTlsTest extends TestCase
{
    public function testNodeCertificatesAreVerifiedOutsideProduction(): void
    {
        $node = $this->createStub(Node::class);
        $node->method('getConnectionAddress')->willReturn('https://node.example.test');
        $node->method('getDecryptedKey')->willReturn('unused');

        $client = $this->app->make(DaemonConfigurationRepository::class)->setNode($node)->getHttpClient();

        $this->assertTrue($this->app->environment('testing'));
        $this->assertTrue($client->getConfig('verify'));
    }
}
