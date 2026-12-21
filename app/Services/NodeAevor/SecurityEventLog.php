<?php

namespace Pterodactyl\Services\NodeAevor;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Durable, minimal account security event history; delivery integration belongs to Stage 13. */
final class SecurityEventLog
{
    private const KINDS = ['account.session.started','account.session.revoked','account.session.ended','account.credential.issued','account.credential.revoked','account.device.enrolled','account.device.revoked','account.device.recognized','account.passkey.enrolled','account.passkey.revoked','account.identity.linked','account.identity.revoked'];

    public static function append(int $userId, string $kind, string $subjectId): void
    {
        if ($userId < 1 || !in_array($kind,self::KINDS,true) || !Str::isUuid($subjectId)) { throw new \InvalidArgumentException('Invalid security event.'); }
        DB::table('nodeaevor_security_events')->insert(['event_id'=>(string)Str::uuid(),'user_id'=>$userId,
            'kind'=>$kind,'subject_id'=>$subjectId,'occurred_at'=>time()]);
    }

    public static function history(int $userId): array
    {
        return DB::table('nodeaevor_security_events')->where('user_id',$userId)->orderByDesc('id')->limit(50)
            ->select('event_id','kind','occurred_at')->get()->all();
    }

    public static function prune(): int
    {
        return DB::table('nodeaevor_security_events')->where('occurred_at','<',time()-30*86400)->delete();
    }
}
