<?php

namespace Pterodactyl\Services\NodeAevor;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Pterodactyl\Models\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class ExternalIdentities
{
    public function __construct(private SessionRegistry $sessions,private ExternalProviders $providers,private IdentityChallenges $challenges) {}

    public function start(Request $request,string $name,?User $user): string
    {
        $provider=$this->providers->requireConfig($name);
        $proof=$this->providers->newProof($provider);
        $kind=($user?'oauth-link:':'oauth-login:').$name;
        $state=$this->challenges->issue($request,$kind,$user,$proof,300);
        return $this->providers->authorizeUrl($provider,$proof,$state);
    }

    public function proof(Request $request,string $name,?User $user,string $state,string $code): array
    {
        $provider=$this->providers->requireConfig($name);
        $proof=$this->challenges->consume($request,($user?'oauth-link:':'oauth-login:').$name,$state,$user);
        $identity=$this->providers->verify($provider,$proof,$code);
        return [$provider,$identity];
    }

    public function link(Request $request,User $user,array $provider,string $hash): void
    {
        DB::transaction(function () use ($request,$user,$provider,$hash) {
            $fresh=User::query()->lockForUpdate()->findOrFail($user->id);
            $session=$this->sessions->current($request,$fresh);
            if (!$session || !SessionPolicy::recent($session,time()) || !$fresh->use_totp || !hash_equals(LoginChallenge::stamp($fresh),LoginChallenge::stamp($user))) { throw new AccessDeniedHttpException('Identity link refused.'); }
            if (DB::table('nodeaevor_external_identities')->where('identity_hash',$hash)->orWhere(fn($q)=>$q->where('user_id',$fresh->id)->where('provider',$provider['name']))->exists()) { throw new AccessDeniedHttpException('Identity link refused.'); }
            $id=(string)Str::uuid();
            DB::table('nodeaevor_external_identities')->insert(['id'=>$id,'user_id'=>$fresh->id,'provider'=>$provider['name'],'identity_hash'=>$hash,'provider_stamp'=>$provider['stamp'],'credential_stamp'=>LoginChallenge::stamp($fresh),'created_at'=>time()]);
            SecurityEventLog::append($fresh->id,'account.identity.linked',$id);
        });
    }

    public static function eligible(User $user,object $row,array $provider): bool
    {
        return $user->use_totp && (int)$row->user_id===$user->id && $row->provider===$provider['name']
            && hash_equals($row->provider_stamp,$provider['stamp']) && hash_equals($row->credential_stamp,LoginChallenge::stamp($user));
    }

    public function loginDetails(array $provider,string $hash): array
    {
        $candidate=DB::table('nodeaevor_external_identities')->where('identity_hash',$hash)->first();
        if (!$candidate) { throw new AccessDeniedHttpException('Identity sign-in refused.'); }
        return DB::transaction(function () use ($provider,$candidate) {
            $user=User::query()->lockForUpdate()->findOrFail($candidate->user_id);
            $row=DB::table('nodeaevor_external_identities')->where('id',$candidate->id)->lockForUpdate()->first();
            if (!$row || !self::eligible($user,$row,$provider)) { throw new AccessDeniedHttpException('Identity sign-in refused.'); }
            return ['user_id'=>$user->id,'token_value'=>Str::random(64),'credential_stamp'=>LoginChallenge::stamp($user),
                'expires_at'=>\Carbon\CarbonImmutable::now()->addMinutes(5),'nodeaevor_external_id'=>$row->id,'nodeaevor_external_provider'=>$row->provider];
        });
    }

    public function listing(User $user): array
    {
        return DB::table('nodeaevor_external_identities')->where('user_id',$user->id)->get()->map(function ($row) use ($user) {
            $provider=$this->providers->config($row->provider);
            return ['id'=>$row->id,'provider'=>$row->provider,'created_at'=>(int)$row->created_at,'active'=>$provider && self::eligible($user,$row,$provider)];
        })->all();
    }

    public function revoke(Request $request,User $user,string $id,string $password): void
    {
        $this->sessions->stepUp($request,$user,$password);
        DB::transaction(function () use ($request,$user,$id) {
            $fresh=User::query()->lockForUpdate()->findOrFail($user->id);
            if (!hash_equals(LoginChallenge::stamp($fresh),LoginChallenge::stamp($user)) || !$this->sessions->current($request,$fresh)) { throw new AccessDeniedHttpException('Sign in again.'); }
            $row=DB::table('nodeaevor_external_identities')->where('user_id',$user->id)->where('id',$id)->lockForUpdate()->first();
            if ($row) {
                SecurityEventLog::append($user->id,'account.identity.revoked',$id);
                DB::table('nodeaevor_external_identities')->where('id',$id)->delete();
            }
        });
    }
}
