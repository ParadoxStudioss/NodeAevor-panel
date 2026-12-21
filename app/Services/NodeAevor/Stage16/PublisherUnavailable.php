<?php
namespace Pterodactyl\Services\NodeAevor\Stage16;
final class PublisherUnavailable extends \RuntimeException {
    public function __construct(public readonly int $status=0){parent::__construct('Publisher metadata unavailable. Retry later.');}
}
