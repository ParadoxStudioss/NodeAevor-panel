<?php

namespace Pterodactyl\Tests\Integration\Api\Remote;

use Pterodactyl\Models\Node;
use Pterodactyl\Models\Location;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\ServerTransfer;
use Pterodactyl\Tests\Integration\IntegrationTestCase;

class ServerTransferControllerTest extends IntegrationTestCase
{
    protected ServerTransfer $transfer;

    public function setup(): void
    {
        parent::setUp();

        $server = $this->createServerModel();

        $new = Node::factory()
            ->for(Location::factory())
            ->has(Allocation::factory())
            ->create();

        $new->allocations->first()->update(['server_id'=>$server->id]);
        $this->transfer = ServerTransfer::factory()->for($server)->create([
            'old_allocation' => $server->allocation_id,
            'new_allocation' => $new->allocations->first()->id,
            'new_node' => $new->id,
            'old_node' => $server->node_id,
        ]);
    }

    public function testSuccessStatusUpdateCanBeSentFromNewNode(): void
    {
        $server = $this->transfer->server;
        $newNode = $this->transfer->newNode;

        $this
            ->withHeader('Authorization', "Bearer $newNode->daemon_token_id." . $newNode->getDecryptedKey())
            ->postJson("/api/remote/servers/{$server->uuid}/transfer/success")
            ->assertNoContent();

        $this->assertTrue($this->transfer->refresh()->successful);
    }

    public function testFailureStatusUpdateCanBeSentFromOldNode(): void
    {
        $server = $this->transfer->server;
        $oldNode = $this->transfer->oldNode;

        $this->withHeader('Authorization', "Bearer $oldNode->daemon_token_id." . $oldNode->getDecryptedKey())
            ->postJson("/api/remote/servers/{$server->uuid}/transfer/failure")
            ->assertNoContent();

        $this->assertFalse($this->transfer->refresh()->successful);
    }

    public function testFailureStatusUpdateCanBeSentFromNewNode(): void
    {
        $server = $this->transfer->server;
        $newNode = $this->transfer->newNode;

        $this->withHeader('Authorization', "Bearer $newNode->daemon_token_id." . $newNode->getDecryptedKey())
            ->postJson("/api/remote/servers/{$server->uuid}/transfer/failure")
            ->assertNoContent();

        $this->assertFalse($this->transfer->refresh()->successful);
    }

    public function testSuccessStatusUpdateCannotBeSentFromOldNode(): void
    {
        $server = $this->transfer->server;
        $oldNode = $this->transfer->oldNode;

        $this->withHeader('Authorization', "Bearer $oldNode->daemon_token_id." . $oldNode->getDecryptedKey())
            ->postJson("/api/remote/servers/{$server->uuid}/transfer/success")
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'HttpForbiddenException')
            ->assertJsonPath('errors.0.detail', 'Requesting node does not have permission to access this server.');

        $this->assertNull($this->transfer->refresh()->successful);
    }

    public function testSuccessStatusUpdateCannotBeSentFromUnauthorizedNode(): void
    {
        $server = $this->transfer->server;
        $node = Node::factory()->for(Location::factory())->create();

        $this->withHeader('Authorization', "Bearer $node->daemon_token_id." . $node->getDecryptedKey())
            ->postJson("/api/remote/servers/$server->uuid/transfer/success")
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'HttpForbiddenException')
            ->assertJsonPath('errors.0.detail', 'Requesting node does not have permission to access this server.');

        $this->assertNull($this->transfer->refresh()->successful);
    }

    public function testFailureStatusUpdateCannotBeSentFromUnauthorizedNode(): void
    {
        $server = $this->transfer->server;
        $node = Node::factory()->for(Location::factory())->create();

        $this->withHeader('Authorization', "Bearer $node->daemon_token_id." . $node->getDecryptedKey())
            ->postJson("/api/remote/servers/$server->uuid/transfer/failure")->assertForbidden()
            ->assertJsonPath('errors.0.code', 'HttpForbiddenException')
            ->assertJsonPath('errors.0.detail', 'Requesting node does not have permission to access this server.');

        $this->assertNull($this->transfer->refresh()->successful);
    }

    public function testPairedSourceFailureRetainsReservation(): void
    {
        $attempt = bin2hex(random_bytes(16));
        $this->transfer->forceFill(['nodeaevor_attempt'=>$attempt])->saveOrFail();
        $server=$this->transfer->server;
        $node=$this->transfer->oldNode;
        $this->withHeader('Authorization', "Bearer $node->daemon_token_id.".$node->getDecryptedKey())
            ->postJson("/api/remote/servers/{$server->uuid}/transfer/failure",['transfer_attempt'=>$attempt])->assertNoContent();
        $this->assertNull($this->transfer->refresh()->successful);
        $this->assertSame($server->id,Allocation::query()->findOrFail($this->transfer->new_allocation)->server_id);
        $this->assertSame($node->id,$server->refresh()->node_id);
    }

    public function testPairedTargetRejectsStaleAttempt(): void
    {
        $attempt=bin2hex(random_bytes(16));
        $this->transfer->forceFill(['nodeaevor_attempt'=>$attempt])->saveOrFail();
        $server=$this->transfer->server;$node=$this->transfer->newNode;
        $this->withHeader('Authorization', "Bearer $node->daemon_token_id.".$node->getDecryptedKey())
            ->postJson("/api/remote/servers/{$server->uuid}/transfer/success",['transfer_attempt'=>str_repeat('b',32)])->assertConflict();
        $this->assertNull($this->transfer->refresh()->successful);
    }

    public function testPairedTargetCommitIsIdempotent(): void
    {
        $attempt=bin2hex(random_bytes(16));
        $this->transfer->forceFill(['nodeaevor_attempt'=>$attempt])->saveOrFail();
        $server=$this->transfer->server;$node=$this->transfer->newNode;
        $this->withHeader('Authorization', "Bearer $node->daemon_token_id.".$node->getDecryptedKey());
        for($i=0;$i<2;$i++)$this->postJson("/api/remote/servers/{$server->uuid}/transfer/success",['transfer_attempt'=>$attempt])->assertNoContent();
        $this->assertTrue($this->transfer->refresh()->successful);
        $this->assertSame($node->id,$server->refresh()->node_id);
        $this->assertSame($server->id,Allocation::query()->findOrFail($this->transfer->new_allocation)->server_id);
        $this->assertNull(Allocation::query()->findOrFail($this->transfer->old_allocation)->server_id);
    }
}
