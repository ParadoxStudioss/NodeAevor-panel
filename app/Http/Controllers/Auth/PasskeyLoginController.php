<?php

namespace Pterodactyl\Http\Controllers\Auth;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passkeys\Actions\{GenerateVerificationOptions,VerifyPasskey};
use Laravel\Passkeys\Support\WebAuthn;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\{IdentityChallenges,LoginChallenge,PasskeyPolicy};
use Pterodactyl\Http\Controllers\Controller;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Webauthn\{PublicKeyCredential,PublicKeyCredentialRequestOptions};

/** A verified passkey replaces the password proof, never the existing TOTP checkpoint. */
final class PasskeyLoginController extends Controller
{
    public function status(Request $request): array { return ['enabled'=>PasskeyPolicy::enabled($request)]; }

    public function options(Request $request, IdentityChallenges $challenges, GenerateVerificationOptions $generate): array
    {
        PasskeyPolicy::requireEnabled($request);
        $request->session()->forget('auth_confirmation_token');
        $options=$generate();
        return ['ceremony'=>$challenges->issue($request,'passkey-login',null,['options'=>WebAuthn::toJson($options)]), 'options'=>WebAuthn::toBrowserArray($options)];
    }

    public function verify(Request $request, IdentityChallenges $challenges, VerifyPasskey $verify): array
    {
        PasskeyPolicy::requireEnabled($request);
        $request->session()->forget('auth_confirmation_token');
        $data=$request->validate(['ceremony'=>'required|string|size:64','credential'=>'required|array']);
        $challenge=$challenges->consume($request,'passkey-login',$data['ceremony'],null);
        $json=json_encode($data['credential'],JSON_THROW_ON_ERROR);
        if (strlen($json)>32768) { throw new AccessDeniedHttpException('Invalid passkey proof.'); }
        try {
            $credential=WebAuthn::fromJson($json,PublicKeyCredential::class);
            $options=WebAuthn::fromJson($challenge['options'],PublicKeyCredentialRequestOptions::class);
            $candidate=$verify->getPasskey($credential);
            $details=DB::transaction(function () use ($candidate,$credential,$options,$verify) {
                $user=User::query()->lockForUpdate()->findOrFail($candidate->user_id);
                if (!PasskeyPolicy::eligible($user,$candidate)) { throw new AccessDeniedHttpException('Passkey unavailable.'); }
                $key=$verify($credential,$options,$user);
                if (!PasskeyPolicy::eligible($user,$key)) { throw new AccessDeniedHttpException('Passkey unavailable.'); }
                return ['user_id'=>$user->id,'token_value'=>Str::random(64),'credential_stamp'=>LoginChallenge::stamp($user),
                    'expires_at'=>CarbonImmutable::now()->addMinutes(5),'nodeaevor_passkey_id'=>$key->id];
            });
        } catch (\Throwable) {
            throw new AccessDeniedHttpException('Passkey verification refused.');
        }
        $request->session()->regenerate(true);
        $request->session()->put('auth_confirmation_token',$details);
        return ['data'=>['complete'=>false,'confirmation_token'=>$details['token_value']]];
    }
}
