<?php

namespace Pterodactyl\Services\NodeAevor;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Opt-in browser session registry. Never enroll a session from a bearer token or remember cookie. */
final class SessionRegistry
{
    public function enabled(): bool
    {
        return (bool) config('nodeaevor.sessions.enabled', false);
    }

    private function binding(Request $request): string
    {
        if (!$request->hasSession() || !config('app.key')) {
            throw new AccessDeniedHttpException('Tracked browser session required.');
        }
        return hash_hmac('sha256', 'nodeaevor-session-v1:' . $request->session()->getId(), (string) config('app.key'));
    }

    // Called only after a successful credential/MFA flow and session rotation.
    public function register(Request $request, User $user): void
    {
        if (!$this->enabled()) { return; }
        $now = time();
        $binding = $this->binding($request);
        DB::transaction(function () use ($user, $now, $binding) {
            $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
            if (!hash_equals(LoginChallenge::stamp($fresh), LoginChallenge::stamp($user))) {
                throw new AccessDeniedHttpException('Credentials changed; sign in again.');
            }
            // Bound storage per account. Revoke oldest sessions rather than silently reactivating them.
            $rows = DB::table('nodeaevor_sessions')->where('user_id', $user->id)->whereNull('revoked_at')
                ->where('expires_at', '>', $now)->orderBy('authenticated_at')->orderBy('id')->lockForUpdate()->get();
            foreach ($rows->take(max(0, $rows->count() - 24)) as $row) {
                DB::table('nodeaevor_sessions')->where('id', $row->id)->update(['revoked_at' => $now]);
                SecurityEventLog::append($user->id,'account.session.revoked',$row->id);
            }
            $id = (string) Str::uuid();
            DB::table('nodeaevor_sessions')->insert([
                'id' => $id, 'user_id' => $user->id, 'binding' => $binding,
                'credential_stamp' => LoginChallenge::stamp($fresh), 'authenticated_at' => $now,
                'last_seen_at' => $now, 'expires_at' => $now + SessionPolicy::ABSOLUTE_SECONDS,
            ]);
            SecurityEventLog::append($user->id,'account.session.started',$id);
        });
    }

    public function current(Request $request, User $user, bool $touch = false): ?object
    {
        if (!$this->enabled() || !$request->hasSession()) { return null; }
        $now = time();
        $row = DB::table('nodeaevor_sessions')->where('binding', $this->binding($request))->first();
        if (!$row || !SessionPolicy::active($row, $user->id, LoginChallenge::stamp($user), $now, max(60, (int) config('session.lifetime') * 60))) {
            return null;
        }
        if ($touch && (int) $row->last_seen_at < $now - 60) {
            if (DB::table('nodeaevor_sessions')->where('id', $row->id)->whereNull('revoked_at')
                ->where('last_seen_at', '<', $now)->where('expires_at', '>', $now)->update(['last_seen_at' => $now]) !== 1) {
                // A concurrent request may already have advanced the timestamp.
                $row = DB::table('nodeaevor_sessions')->where('id', $row->id)->first();
                if (!$row || !SessionPolicy::active($row, $user->id, LoginChallenge::stamp($user), time(), max(60, (int) config('session.lifetime') * 60))) { return null; }
            }
        }
        return $row;
    }

    public function stepUp(Request $request, User $user, string $password, bool $requireMfa = false): object
    {
        $row = $this->current($request, $user);
        if (!$row || !SessionPolicy::recent($row, time()) || ($requireMfa && !$user->use_totp)
            || !password_verify($password, $user->password)) {
            throw new AccessDeniedHttpException('Sign in again and confirm your current password.');
        }
        return $row;
    }

    public function list(Request $request, User $user): array
    {
        $current = $this->current($request, $user);
        if (!$current) { throw new AccessDeniedHttpException('Tracked browser session required.'); }
        $now = time();
        $rows = DB::table('nodeaevor_sessions')->where('user_id', $user->id)->whereNull('revoked_at')
            ->where('expires_at', '>', $now)->orderByDesc('last_seen_at')->limit(25)->get();
        $result = [];
        foreach ($rows as $row) {
            if (!SessionPolicy::active($row, $user->id, LoginChallenge::stamp($user), $now, max(60, (int) config('session.lifetime') * 60))) { continue; }
            $result[] = ['id' => $row->id, 'authenticated_at' => (int) $row->authenticated_at,
                'last_seen_at' => (int) $row->last_seen_at, 'expires_at' => (int) $row->expires_at,
                'current' => $row->id === $current->id];
        }
        return $result;
    }

    public function revokeOther(Request $request, User $user, string $id, string $password): void
    {
        $current = $this->stepUp($request, $user, $password);
        if ($current->id === $id) { throw new AccessDeniedHttpException('Use Sign out to end this session.'); }
        DB::transaction(function () use ($user,$id) {
            if (DB::table('nodeaevor_sessions')->where('user_id', $user->id)->where('id', $id)->whereNull('revoked_at')->update(['revoked_at' => time()]) === 1) {
                SecurityEventLog::append($user->id,'account.session.revoked',$id);
            }
        });
    }

    public function revokeCurrent(Request $request, User $user): void
    {
        if ($this->enabled() && $request->hasSession()) {
            DB::transaction(function () use ($request,$user) {
                $row=DB::table('nodeaevor_sessions')->where('binding',$this->binding($request))->where('user_id',$user->id)->whereNull('revoked_at')->lockForUpdate()->first();
                if ($row) {
                    DB::table('nodeaevor_sessions')->where('id',$row->id)->update(['revoked_at'=>time()]);
                    SecurityEventLog::append($user->id,'account.session.ended',$row->id);
                }
            });
        }
    }

    public function prune(): int
    {
        $cutoff = time() - 30 * 86400;
        return DB::table('nodeaevor_sessions')->where(function ($query) use ($cutoff) {
            $query->where('expires_at', '<', $cutoff)->orWhere('revoked_at', '<', $cutoff);
        })->delete();
    }
}
