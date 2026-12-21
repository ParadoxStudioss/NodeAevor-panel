<?php

namespace Pterodactyl\Services\NodeAevor;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** One-use, session-bound identity ceremonies shared by all PHP workers. */
final class IdentityChallenges
{
    public static function origin(): ?string
    {
        $parts = parse_url((string) config('app.url'));
        if (!$parts || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || !in_array($parts['path'] ?? '', ['', '/'], true)) {
            return null;
        }
        return 'https://' . strtolower($parts['host']) . (isset($parts['port']) && $parts['port'] !== 443 ? ':' . $parts['port'] : '');
    }

    public static function secure(Request $request): bool
    {
        $origin = self::origin();
        return $origin !== null && $request->isSecure() && $request->getSchemeAndHttpHost() === $origin
            && config('session.secure') === true && $request->hasSession() && (bool) config('app.key')
            && app(SessionRegistry::class)->enabled();
    }

    private static function binding(Request $request): string
    {
        if (!self::secure($request)) { throw new AccessDeniedHttpException('Secure tracked browser required.'); }
        return hash_hmac('sha256', 'identity:v1:' . $request->session()->getId(), (string) config('app.key'));
    }

    public function issue(Request $request, string $kind, ?User $user, array $payload, int $ttl = 120): string
    {
        if (!preg_match('/\A[a-z0-9:-]{1,64}\z/D', $kind) || $ttl < 30 || $ttl > 300) {
            throw new \InvalidArgumentException('Invalid identity ceremony.');
        }
        $binding = self::binding($request);
        $token = bin2hex(random_bytes(32));
        DB::transaction(function () use ($token,$binding,$kind,$user,$payload,$ttl) {
            DB::table('nodeaevor_identity_challenges')->where('binding',$binding)->where('kind',$kind)->delete();
            DB::table('nodeaevor_identity_challenges')->insert([
                'id'=>hash('sha256',$token), 'binding'=>$binding, 'kind'=>$kind, 'user_id'=>$user?->id,
                'credential_stamp'=>$user ? LoginChallenge::stamp($user) : null,
                'payload'=>Crypt::encryptString(json_encode($payload, JSON_THROW_ON_ERROR)), 'expires_at'=>time()+$ttl,
            ]);
        });
        return $token;
    }

    public function consume(Request $request, string $kind, string $token, ?User $user): array
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/D',$token)) { throw new AccessDeniedHttpException('Identity ceremony expired.'); }
        $binding=self::binding($request);
        // Commit consumption before parsing or cryptographic verification. Failed proofs cannot replay.
        $row=DB::transaction(function () use ($token,$binding,$kind,$user) {
            $row=DB::table('nodeaevor_identity_challenges')->where('id',hash('sha256',$token))->where('binding',$binding)->where('kind',$kind)->lockForUpdate()->first();
            if (!$row || ($row->user_id === null ? null : (int)$row->user_id) !== $user?->id) { return null; }
            DB::table('nodeaevor_identity_challenges')->where('id',$row->id)->delete();
            return $row;
        });
        if (!$row || (int)$row->expires_at <= time() || ($user && !hash_equals((string)$row->credential_stamp,LoginChallenge::stamp($user)))) {
            throw new AccessDeniedHttpException('Identity ceremony expired.');
        }
        return json_decode(Crypt::decryptString($row->payload),true,512,JSON_THROW_ON_ERROR);
    }

    public static function prune(): int
    {
        return DB::table('nodeaevor_identity_challenges')->where('expires_at','<=',time())->delete();
    }
}
