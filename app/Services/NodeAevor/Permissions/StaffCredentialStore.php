<?php

namespace Pterodactyl\Services\NodeAevor\Permissions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\LoginChallenge;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Services\NodeAevor\SecurityEventLog;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Separate read-only staff credential namespace; never accepted by the legacy client or application APIs. */
final class StaffCredentialStore
{
    public function __construct(private RoleStore $roles, private OwnershipService $owners) {}

    private function head(object $ownership): string
    {
        // Role edits, assignment edits, and ownership transfers conservatively invalidate all issued scoped credentials.
        return hash('sha256', $ownership->revision . ':' . (DB::table('nodeaevor_role_events')->orderByDesc('id')->value('digest') ?? str_repeat('0',64)));
    }

    public function target(int $server): ?object
    {
        return DB::table('servers as s')->join('nodes as n','s.node_id','=','n.id')->where('s.id',$server)
            ->select('s.id','s.name','s.node_id','n.location_id')->first();
    }

    private function allowed(User $user, object $target): bool
    {
        return $this->roles->decide($user,'servers.read',['server_id'=>(int)$target->id,'node_id'=>(int)$target->node_id,'location_id'=>(int)$target->location_id])['allowed'];
    }

    public function issue(User $user, int $server, int $minutes, ?string $ip): array
    {
        if (!config('nodeaevor.roles.inspection_enabled') || $minutes < 1 || $minutes > StaffCredentialPolicy::MAX_MINUTES) { throw new AccessDeniedHttpException('Scoped credential issuance unavailable.'); }
        $ip = StaffCredentialPolicy::normalizeIp($ip);
        return $this->owners->locked(function ($state) use ($user,$server,$minutes,$ip) {
            $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
            $target = $this->target($server);
            if (!$target || !hash_equals(LoginChallenge::stamp($fresh),LoginChallenge::stamp($user))
                || !$this->roles->decide($fresh,'api_tokens.create',[])['allowed'] || !$this->allowed($fresh,$target)) { throw new AccessDeniedHttpException('Credential scope not granted.'); }
            $now=time();
            if (DB::table('nodeaevor_staff_credentials')->where('user_id',$fresh->id)->whereNull('revoked_at')->where('expires_at','>',$now)->count() >= 10) { throw new AccessDeniedHttpException('Active scoped credential limit reached.'); }
            $secret=StaffCredentialPolicy::PREFIX.bin2hex(random_bytes(32)); $id=(string)Str::uuid();
            DB::table('nodeaevor_staff_credentials')->insert(['id'=>$id,'user_id'=>$fresh->id,'server_id'=>$server,'secret_hash'=>hash('sha256',$secret),
                'credential_stamp'=>LoginChallenge::stamp($fresh),'role_head'=>$this->head($state),'allowed_ip'=>$ip,'created_at'=>$now,'expires_at'=>$now+$minutes*60]);
            SecurityEventLog::append($fresh->id,'account.credential.issued',$id);
            return ['id'=>$id,'token'=>$secret,'expires_at'=>$now+$minutes*60];
        });
    }

    public function list(User $user): array
    {
        return DB::table('nodeaevor_staff_credentials')->where('user_id',$user->id)->whereNull('revoked_at')->where('expires_at','>',time())
            ->select('id','server_id','allowed_ip','created_at','expires_at','last_used_at')->orderByDesc('created_at')->limit(10)->get()->all();
    }

    public function revoke(User $user, string $id): void
    {
        DB::transaction(function () use ($user,$id) {
            if (DB::table('nodeaevor_staff_credentials')->where('user_id',$user->id)->where('id',$id)->whereNull('revoked_at')->update(['revoked_at'=>time()]) === 1) {
                SecurityEventLog::append($user->id,'account.credential.revoked',$id);
            }
        });
    }

    public function inspect(?string $secret, int $server, ?string $ip): ?object
    {
        if (!config('nodeaevor.roles.inspection_enabled') || !StaffCredentialPolicy::validToken($secret)) { return null; }
        return $this->owners->locked(function ($state) use ($secret,$server,$ip) {
            $row = DB::table('nodeaevor_staff_credentials')->where('secret_hash',hash('sha256',$secret))->lockForUpdate()->first();
            if (!$row) { return null; }
            $fresh=User::query()->find($row->user_id);
            if (!$fresh || !$fresh->use_totp || !StaffCredentialPolicy::usable($row,$server,time(),LoginChallenge::stamp($fresh),$this->head($state),$ip)) { return null; }
            $target=$this->target($server);
            if (!$target || !$this->allowed($fresh,$target) || !$this->roles->decide($fresh,'api_tokens.create',[])['allowed']) { return null; }
            DB::table('nodeaevor_staff_credentials')->where('id',$row->id)->update(['last_used_at'=>time()]);
            return $target;
        });
    }

    public function prune(): int
    {
        $cutoff=time()-30*86400;
        return DB::table('nodeaevor_staff_credentials')->where(function ($q) use ($cutoff) { $q->where('expires_at','<',$cutoff)->orWhere('revoked_at','<',$cutoff); })->delete();
    }
}
