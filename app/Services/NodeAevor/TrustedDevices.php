<?php

namespace Pterodactyl\Services\NodeAevor;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Recognizes an explicitly enrolled browser. NEVER satisfies an authentication factor. */
final class TrustedDevices
{
    public const COOKIE = 'nodeaevor_device_v1';
    public const LIFETIME = 30 * 86400;

    public function __construct(private SessionRegistry $sessions) {}

    public function enabled(): bool
    {
        return $this->sessions->enabled() && (bool) config('nodeaevor.account.trusted_devices', false);
    }

    private function secure(Request $request): bool
    {
        return $request->isSecure() && config('session.secure') === true;
    }

    /** Advisory UI state only. Enrollment and revocation always repeat step-up. */
    public function managementStatus(Request $request, User $user): array
    {
        if (!$this->enabled()) {
            return ['state' => 'disabled'];
        }
        if (!$this->secure($request)) {
            return ['state' => 'secure_connection_required'];
        }
        if (!$user->use_totp) {
            return ['state' => 'mfa_required'];
        }

        $session = $this->sessions->current($request, $user);
        $now = time();
        if (!$session || !SessionPolicy::recent($session, $now)) {
            return ['state' => 'sign_in_required'];
        }

        return [
            'state' => 'ready',
            'remaining_seconds' => (int) $session->authenticated_at + SessionPolicy::STEP_UP_SECONDS - $now,
        ];
    }

    public static function usable(object $row, int $userId, string $stamp, int $now): bool
    {
        return (int)$row->user_id === $userId && $row->revoked_at === null && (int)$row->created_at <= $now
            && (int)$row->expires_at > $now && hash_equals($row->credential_stamp, $stamp);
    }

    public function recognize(Request $request, User $user): ?object
    {
        if (!$this->enabled() || !$this->secure($request) || !$user->use_totp) { return null; }
        $secret = $request->cookie(self::COOKIE);
        if (!is_string($secret) || !preg_match('/\A[a-f0-9]{64}\z/D', $secret)) { return null; }
        $row = DB::table('nodeaevor_trusted_devices')->where('secret_hash',hash('sha256',$secret))->first();
        return $row && self::usable($row,$user->id,LoginChallenge::stamp($user),time()) ? $row : null;
    }

    public function list(Request $request, User $user): array
    {
        if (!$this->enabled() || !$this->secure($request) || !$this->sessions->current($request,$user)) { return []; }
        $current=$this->recognize($request,$user); $now=time(); $result=[];
        foreach (DB::table('nodeaevor_trusted_devices')->where('user_id',$user->id)->whereNull('revoked_at')->where('expires_at','>',$now)->orderByDesc('created_at')->limit(10)->get() as $row) {
            if (self::usable($row,$user->id,LoginChallenge::stamp($user),$now)) {
                $result[]=['id'=>$row->id,'created_at'=>(int)$row->created_at,'expires_at'=>(int)$row->expires_at,'current'=>$current && $row->id===$current->id];
            }
        }
        return $result;
    }

    public function enroll(Request $request, User $user, string $password): void
    {
        if (!$this->enabled() || !$this->secure($request)) { throw new AccessDeniedHttpException('Trusted devices require HTTPS and tracked sessions.'); }
        $this->sessions->stepUp($request,$user,$password,true);
        if ($this->recognize($request,$user)) { return; }
        $secret=bin2hex(random_bytes(32)); $now=time();
        DB::transaction(function () use ($user,$secret,$now,$request) {
            $fresh=User::query()->lockForUpdate()->findOrFail($user->id);
            if (!$fresh->use_totp || !hash_equals(LoginChallenge::stamp($fresh),LoginChallenge::stamp($user)) || !$this->sessions->current($request,$fresh)) { throw new AccessDeniedHttpException('Sign in again.'); }
            $rows=DB::table('nodeaevor_trusted_devices')->where('user_id',$user->id)->whereNull('revoked_at')->where('expires_at','>',$now)->lockForUpdate()->get();
            if ($rows->count() >= 10) { throw new AccessDeniedHttpException('Revoke an existing device first.'); }
            $id=(string)Str::uuid();
            DB::table('nodeaevor_trusted_devices')->insert(['id'=>$id,'user_id'=>$user->id,'secret_hash'=>hash('sha256',$secret),'credential_stamp'=>LoginChallenge::stamp($fresh),'created_at'=>$now,'expires_at'=>$now+self::LIFETIME]);
            SecurityEventLog::append($user->id,'account.device.enrolled',$id);
        });
        // Host-only, encrypted by Laravel, HTTP-only, HTTPS and strict SameSite.
        Cookie::queue(new \Symfony\Component\HttpFoundation\Cookie(self::COOKIE,$secret,$now+self::LIFETIME,'/',null,true,true,false,'strict'));
    }

    public function revoke(Request $request, User $user, string $id, string $password): void
    {
        if (!$this->enabled() || !$this->secure($request)) { throw new AccessDeniedHttpException('Trusted devices unavailable.'); }
        $this->sessions->stepUp($request,$user,$password,true);
        DB::transaction(function () use ($user,$id) {
            if (DB::table('nodeaevor_trusted_devices')->where('user_id',$user->id)->where('id',$id)->whereNull('revoked_at')->update(['revoked_at'=>time()])===1) {
                SecurityEventLog::append($user->id,'account.device.revoked',$id);
            }
        });
    }

    public function prune(): int
    {
        $cutoff=time()-30*86400;
        return DB::table('nodeaevor_trusted_devices')->where(function ($q) use ($cutoff) { $q->where('expires_at','<',$cutoff)->orWhere('revoked_at','<',$cutoff); })->delete();
    }
}
