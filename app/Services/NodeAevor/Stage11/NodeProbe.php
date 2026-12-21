<?php
namespace Pterodactyl\Services\NodeAevor\Stage11;
use Pterodactyl\Models\Node;
interface NodeProbe { public function read(Node $node):array; }
