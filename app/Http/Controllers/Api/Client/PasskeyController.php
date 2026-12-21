<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\TransientToken;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Support\WebAuthn;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\{IdentityChallenges, LoginChallenge, PasskeyPolicy, SecurityEventLog, SessionRegistry};
use Pterodactyl\Http\Controllers\Controller;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Webauthn\{PublicKeyCredential, PublicKeyCredentialCreationOptions};

final class PasskeyController extends Controller
{
    private function browser(Request $request): User
    {
        $user=$request->user();
        if (!$user instanceof User || !$request->hasSession() || !($user->currentAccessToken() instanceof TransientToken)
            || Auth::guard('web')->id() !== $user->id || !app(SessionRegistry::class)->current($request,$user)) {
            throw new AccessDeniedHttpException('Tracked browser authentication required.');
        }
        return $user;
    }

    public function index(Request $request): array
    {
        $user=$this->browser($request);
        $enabled=PasskeyPolicy::enabled($request);
        return ['enabled'=>$enabled,'eligible'=>$enabled && $user->use_totp,'keys'=>$enabled ? $user->passkeys()->get()->map(fn($key)=>[
            'id'=>$key->id,'name'=>$key->name,'created_at'=>$key->created_at?->timestamp,'active'=>PasskeyPolicy::eligible($user,$key),
        ])->all() : []];
    }

    public function options(Request $request, IdentityChallenges $challenges, GenerateRegistrationOptions $generate): array
    {
        PasskeyPolicy::requireEnabled($request);
        $user=$this->browser($request);
        $data=$request->validate(['password'=>'required|string|max:4096']);
        app(SessionRegistry::class)->stepUp($request,$user,$data['password'],true);
        if ($user->passkeys()->count() >= 10) { throw new AccessDeniedHttpException('Revoke an existing passkey first.'); }
        $options=$generate($user);
        return ['ceremony'=>$challenges->issue($request,'passkey-register',$user,['options'=>WebAuthn::toJson($options)]), 'options'=>WebAuthn::toBrowserArray($options)];
    }

    public function store(Request $request, IdentityChallenges $challenges, StorePasskey $store): \Illuminate\Http\Response
    {
        PasskeyPolicy::requireEnabled($request);
        $user=$this->browser($request);
        $data=$request->validate(['password'=>'required|string|max:4096','name'=>'required|string|max:80','ceremony'=>'required|string|size:64','credential'=>'required|array']);
        app(SessionRegistry::class)->stepUp($request,$user,$data['password'],true);
        $challenge=$challenges->consume($request,'passkey-register',$data['ceremony'],$user);
        $json=json_encode($data['credential'],JSON_THROW_ON_ERROR);
        if (strlen($json)>32768) { throw new AccessDeniedHttpException('Invalid passkey proof.'); }
        try {
            $credential=WebAuthn::fromJson($json,PublicKeyCredential::class);
            $options=WebAuthn::fromJson($challenge['options'],PublicKeyCredentialCreationOptions::class);
            DB::transaction(function () use ($user,$request,$data,$credential,$options,$store) {
                $fresh=User::query()->lockForUpdate()->findOrFail($user->id);
                if (!hash_equals(LoginChallenge::stamp($fresh),LoginChallenge::stamp($user)) || !$fresh->use_totp
                    || !app(SessionRegistry::class)->current($request,$fresh) || $fresh->passkeys()->count()>=10) {
                    throw new AccessDeniedHttpException('Passkey enrollment refused.');
                }
                $key=$store($fresh,$data['name'],$credential,$options);
                $key->forceFill(['credential_stamp'=>LoginChallenge::stamp($fresh)])->saveOrFail();
                SecurityEventLog::append($fresh->id,'account.passkey.enrolled',$key->id);
            });
        } catch (\Throwable) {
            // Never log attestation payloads or disclose protocol/parser details.
            throw new AccessDeniedHttpException('Passkey enrollment refused.');
        }
        return response()->noContent();
    }

    public function revoke(Request $request, string $id): \Illuminate\Http\Response
    {
        PasskeyPolicy::requireEnabled($request);
        $user=$this->browser($request);
        $data=$request->validate(['password'=>'required|string|max:4096']);
        app(SessionRegistry::class)->stepUp($request,$user,$data['password']);
        DB::transaction(function () use ($user,$request,$id) {
            $fresh=User::query()->lockForUpdate()->findOrFail($user->id);
            if (!hash_equals(LoginChallenge::stamp($fresh),LoginChallenge::stamp($user)) || !app(SessionRegistry::class)->current($request,$fresh)) { throw new AccessDeniedHttpException('Sign in again.'); }
            $key=$fresh->passkeys()->whereKey($id)->lockForUpdate()->firstOrFail();
            SecurityEventLog::append($fresh->id,'account.passkey.revoked',$key->id);
            $key->delete();
        });
        return response()->noContent();
    }
}
