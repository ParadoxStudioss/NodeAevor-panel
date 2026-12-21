<?php

namespace Pterodactyl\Services\Nodes;

use Pterodactyl\Models\Node;
use Illuminate\Contracts\Translation\Translator;
use Pterodactyl\Contracts\Repository\NodeRepositoryInterface;
use Pterodactyl\Exceptions\Service\HasActiveServersException;
use Pterodactyl\Contracts\Repository\ServerRepositoryInterface;

class NodeDeletionService
{
    /**
     * NodeDeletionService constructor.
     */
    public function __construct(
        protected NodeRepositoryInterface $repository,
        protected ServerRepositoryInterface $serverRepository,
        protected Translator $translator,
    ) {
    }

    /**
     * Delete a node from the panel if no servers are attached to it.
     *
     * @throws HasActiveServersException
     */
    public function handle(int|Node $node): int
    {
        if ($node instanceof Node) {
            $node = $node->id;
        }

        return \Illuminate\Support\Facades\DB::transaction(function()use($node){
            Node::query()->whereKey($node)->lockForUpdate()->firstOrFail();
            $servers=$this->serverRepository->setColumns('id')->findCountWhere([['node_id','=',$node]]);
            $pending=\Pterodactyl\Models\ServerTransfer::query()->whereNull('successful')->where(function($q)use($node){$q->where('old_node',$node)->orWhere('new_node',$node);})->exists();
            if($servers>0||$pending)throw new HasActiveServersException($this->translator->get('exceptions.node.servers_attached'));
            return $this->repository->delete($node);
        },5);
    }
}
