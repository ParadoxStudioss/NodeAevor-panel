<?php

declare(strict_types=1);
namespace Pterodactyl\Services\NodeAevor\Stage17;

/** Operator-only offline staging authorization. Never authorizes a live mutation. */
final class OfflineEnvelope
{
    public static function issue(array $contract, string $uuid, string $snapshot, string $key, int $now): array
    {
        if (!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid)
            || !preg_match('/^[a-f0-9]{64}$/D', $snapshot) || !preg_match('/^[a-f0-9]{64}$/D', $key)
            || ($contract['schema'] ?? null) !== 1 || ($contract['expires'] ?? 0) <= $now) {
            throw new \InvalidArgumentException('Invalid offline staging authorization.');
        }
        $body = json_encode(['schema'=>1,'purpose'=>'offline-candidate-only','server_uuid'=>$uuid,'snapshot_sha256'=>$snapshot,
            'issued'=>$now,'expires'=>min($now+300,$contract['expires']),'nonce'=>bin2hex(random_bytes(16)), 'contract'=>$contract], JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
        return ['body'=>base64_encode($body),'hmac_sha256'=>hash_hmac('sha256',$body,hex2bin($key))];
    }
}
