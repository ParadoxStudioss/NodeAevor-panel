<?php

namespace Pterodactyl\Services\NodeAevor\Permissions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\LoginChallenge;
use Pterodactyl\Services\NodeAevor\OwnershipService;
use Pterodactyl\Services\NodeAevor\SecurityEventLog;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** Separate staff credential namespace; never accepted by the legacy client or application APIs. */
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
            ->select('s.id','s.uuid','s.owner_id','s.name','s.node_id','n.location_id','n.scheme')->first();
    }

    private function allowed(User $user, object $target, string $action = 'servers.read'): bool
    {
        return $this->roles->decide($user,$action,['server_id'=>(int)$target->id,'node_id'=>(int)$target->node_id,'location_id'=>(int)$target->location_id])['allowed'];
    }

    public function issue(User $user, int $server, int $minutes, ?string $ip, bool $power = false, string $audience = 'staff'): array
    {
        if (!config('nodeaevor.roles.inspection_enabled') || $minutes < 1 || $minutes > StaffCredentialPolicy::MAX_MINUTES) { throw new AccessDeniedHttpException('Scoped credential issuance unavailable.'); }
        if (!in_array($audience,['staff','mcp'],true) || ($audience==='mcp' && (!config('nodeaevor.stage18.mcp') || !config('nodeaevor.sessions.enabled')))) throw new AccessDeniedHttpException('Credential audience unavailable.');
        if ($power && (!config('nodeaevor.roles.scoped_power') || ($audience==='mcp' && !config('nodeaevor.stage18.mcp_power')))) throw new AccessDeniedHttpException('Scoped power unavailable.');
        $ip = StaffCredentialPolicy::normalizeIp($ip);
        return $this->owners->locked(function ($state) use ($user,$server,$minutes,$ip,$power,$audience) {
            $fresh = User::query()->lockForUpdate()->findOrFail($user->id);
            $target = $this->target($server);
            if (!$target || ($audience === 'mcp' && (!$fresh->use_totp || ($power && $target->scheme !== 'https')))
                || !hash_equals(LoginChallenge::stamp($fresh), LoginChallenge::stamp($user))
                || !$this->roles->decide($fresh,'api_tokens.create',[])['allowed'] || !$this->allowed($fresh,$target) || ($power && !$this->allowed($fresh,$target,'servers.power'))) { throw new AccessDeniedHttpException('Credential scope not granted.'); }
            $now=time();
            if (DB::table('nodeaevor_staff_credentials')->where('user_id',$fresh->id)->whereNull('revoked_at')->where('expires_at','>',$now)->count() >= 10) { throw new AccessDeniedHttpException('Active scoped credential limit reached.'); }
            $secret=StaffCredentialPolicy::prefix($audience).bin2hex(random_bytes(32)); $id=(string)Str::uuid();
            DB::table('nodeaevor_staff_credentials')->insert(['id'=>$id,'user_id'=>$fresh->id,'server_id'=>$server,'secret_hash'=>hash('sha256',$secret),
                'audience'=>$audience,'binding_digest'=>$audience==='mcp'?StaffCredentialPolicy::binding($target):null,'power_enabled'=>$power,'credential_stamp'=>LoginChallenge::stamp($fresh),'role_head'=>$this->head($state),'allowed_ip'=>$ip,'created_at'=>$now,'expires_at'=>$now+$minutes*60]);
            SecurityEventLog::append($fresh->id,'account.credential.issued',$id);
            return ['id'=>$id,'token'=>$secret,'expires_at'=>$now+$minutes*60];
        });
    }

    public function list(User $user): array
    {
        return DB::table('nodeaevor_staff_credentials')->where('user_id',$user->id)->whereNull('revoked_at')->where('expires_at','>',time())
            ->select('id','server_id','allowed_ip','created_at','expires_at','last_used_at','power_enabled','audience')->orderByDesc('created_at')->limit(10)->get()->all();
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
            if (!$row || ($row->audience??'staff')!=='staff') { return null; }
            $fresh=User::query()->find($row->user_id);
            if (!$fresh || !$fresh->use_totp || !StaffCredentialPolicy::usable($row,$server,time(),LoginChallenge::stamp($fresh),$this->head($state),$ip)) { return null; }
            $target=$this->target($server);
            if (!$target || !$this->allowed($fresh,$target) || !$this->roles->decide($fresh,'api_tokens.create',[])['allowed']) { return null; }
            DB::table('nodeaevor_staff_credentials')->where('id',$row->id)->update(['last_used_at'=>time()]);
            return $target;
        });
    }

    /** Re-resolve the actor, grant, token, server and node under the role/credential lock. */
    private function powerTarget(object $state, string $secret, int $server, ?string $ip, string $audience = 'staff'): ?array
    {
        if(!config('nodeaevor.roles.inspection_enabled')||!config('nodeaevor.roles.scoped_power')||!StaffCredentialPolicy::validToken($secret,$audience) || ($audience==='mcp'&&(!config('nodeaevor.stage18.mcp')||!config('nodeaevor.stage18.mcp_power')||!config('nodeaevor.sessions.enabled'))))return null;
        $row=DB::table('nodeaevor_staff_credentials')->where('secret_hash',hash('sha256',$secret))->lockForUpdate()->first();
        if(!$row||!$row->power_enabled||($row->audience??'staff')!==$audience)return null;
        $actor=User::query()->lockForUpdate()->find($row->user_id);
        if(!$actor||!$actor->use_totp||!StaffCredentialPolicy::usable($row,$server,time(),LoginChallenge::stamp($actor),$this->head($state),$ip))return null;
        $model=\Pterodactyl\Models\Server::query()->lockForUpdate()->find($server);
        if(!$model)return null;
        $node=DB::table('nodes')->where('id',$model->node_id)->lockForUpdate()->first(['id','location_id']);
        if(!$node)return null;
        $target=(object)['id'=>$model->id,'uuid'=>$model->uuid,'owner_id'=>$model->owner_id,'node_id'=>$node->id,'location_id'=>$node->location_id];
        if($audience==='mcp'&&!hash_equals((string)$row->binding_digest,StaffCredentialPolicy::binding($target)))return null;
        if(!$this->roles->decide($actor,'api_tokens.create',[])['allowed']||!$this->allowed($actor,$target)||!$this->allowed($actor,$target,'servers.power'))return null;
        return [$row,$actor,$model];
    }

    /** Claim once before any external effect. Never retry a claimed/uncertain action. */
    public function power(string $secret,int $server,?string $ip,string $action,string $operation,\Pterodactyl\Repositories\Wings\DaemonPowerRepository $daemon,string $audience='staff'): array
    {
        abort_unless(StaffCredentialPolicy::powerAction($action)&&Str::isUuid($operation),422);
        $operation=strtolower($operation);
        $claim=$this->owners->locked(function($state)use($secret,$server,$ip,$action,$operation,$audience){
            $auth=$this->powerTarget($state,$secret,$server,$ip,$audience);abort_unless($auth,404);
            [$key,$actor,$model]=$auth;
            $prior=DB::table('nodeaevor_staff_power_receipts')->where('id',$operation)->first();
            if($prior){abort_unless($prior->credential_id===$key->id&&(int)$prior->server_id===$server&&$prior->action===$action,409);return ['new'=>false,'state'=>$prior->state];}
            if($audience==='mcp')abort_unless(\Pterodactyl\Services\NodeAevor\Stage18\McpApprovals::approved($key,$operation,$action),403,'A current human approval is required.');
            abort_if(DB::table('nodeaevor_staff_power_receipts')->where('server_id',$server)->whereIn('state',['claimed','uncertain'])->exists(),409,'An unresolved scoped power operation requires local operator review.');
            // Durable claim is committed before the daemon request; lost responses cannot cause automatic replay.
            DB::table('nodeaevor_staff_power_receipts')->insert(['id'=>$operation,'credential_id'=>$key->id,'actor_id'=>$actor->id,'server_id'=>$model->id,'action'=>$action,'state'=>'claimed','created_at'=>time(),'updated_at'=>time()]);
            return ['new'=>true,'state'=>'claimed'];
        });
        if(!$claim['new'])return ['operation'=>$operation,'state'=>$claim['state']];
        try {
            $result=$this->owners->locked(function($state)use($secret,$server,$ip,$action,$operation,$daemon,$audience){
                $auth=$this->powerTarget($state,$secret,$server,$ip,$audience);
                if(!$auth)return 'denied';
                [$key,$actor,$model]=$auth;
                if($audience==='mcp'&&!\Pterodactyl\Services\NodeAevor\Stage18\McpApprovals::approved($key,$operation,$action))return 'denied';
                $receipt=DB::table('nodeaevor_staff_power_receipts')->where('id',$operation)->where('state','claimed')->lockForUpdate()->first();
                if(!$receipt||$receipt->credential_id!==$key->id)return 'denied';
                $model->validateCurrentState();
                \Pterodactyl\Services\NodeAevor\Stage17\LiveCutovers::assertConfigurationUnlocked($model);
                $repo=$daemon->setServer($model);
                $response=$audience==='mcp'?$repo->send($action,true):$repo->send($action);
                if($response->getStatusCode()!==202)return 'uncertain';
                DB::table('nodeaevor_staff_credentials')->where('id',$key->id)->update(['last_used_at'=>time()]);
                \Pterodactyl\Facades\Activity::event('server:power.'.$action)->actor($actor)->subject($model)->property('operation',$operation)->log();
                return 'accepted';
            });
        }catch(\Throwable){$result='uncertain';}
        DB::table('nodeaevor_staff_power_receipts')->where('id',$operation)->where('state','claimed')->update(['state'=>$result,'updated_at'=>time()]);
        return ['operation'=>$operation,'state'=>$result];
    }

    public function mcpContext(?string $secret, ?string $ip, ?callable $effect=null): mixed
    {
        if (!config('nodeaevor.stage18.mcp') || !config('nodeaevor.sessions.enabled') || !config('nodeaevor.roles.inspection_enabled') || !StaffCredentialPolicy::validToken($secret,'mcp')) return null;
        return $this->owners->locked(function($state) use($secret,$ip,$effect) {
            $key=DB::table('nodeaevor_staff_credentials')->where('secret_hash',hash('sha256',$secret))->where('audience','mcp')->lockForUpdate()->first();
            if(!$key)return null;
            $actor=User::query()->lockForUpdate()->find($key->user_id);
            $target=$this->target((int)$key->server_id);
            if(!$actor||!$actor->use_totp||!$target||!StaffCredentialPolicy::usable($key,(int)$key->server_id,time(),LoginChallenge::stamp($actor),$this->head($state),$ip)
                ||!hash_equals((string)$key->binding_digest,StaffCredentialPolicy::binding($target))
                ||!$this->roles->decide($actor,'api_tokens.create',[])['allowed']||!$this->allowed($actor,$target))return null;
            $caps=['inspect'=>true,'metrics'=>$target->scheme==='https'&&$this->allowed($actor,$target,'servers.metrics.read'),
                'power'=>$target->scheme==='https'&&$key->power_enabled&&config('nodeaevor.roles.scoped_power')&&config('nodeaevor.stage18.mcp_power')&&$this->allowed($actor,$target,'servers.power')];
            $ctx=['key'=>$key,'actor'=>$actor,'target'=>$target,'caps'=>$caps];
            DB::table('nodeaevor_staff_credentials')->where('id',$key->id)->update(['last_used_at'=>time()]);
            return $effect ? $effect($ctx) : $ctx;
        });
    }

    public function prune(): int
    {
        $cutoff=time()-30*86400;
        return DB::table('nodeaevor_staff_credentials')->where(function ($q) use ($cutoff) { $q->where('expires_at','<',$cutoff)->orWhere('revoked_at','<',$cutoff); })->delete();
    }
}
