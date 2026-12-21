<?php

namespace Pterodactyl\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\{ExternalIdentities,ExternalProviders,IdentityChallenges};
use Pterodactyl\Http\Controllers\Controller;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class ExternalLoginController extends Controller
{
    public function status(Request $request,ExternalProviders $providers): array
    {
        return ['providers'=>IdentityChallenges::secure($request)?$providers->available():[]];
    }

    public function start(Request $request,ExternalIdentities $identities,string $provider): array
    {
        $request->session()->forget('auth_confirmation_token');
        return ['url'=>$identities->start($request,$provider,null)];
    }

    // Both guest login and authenticated linking share a callback; the session-bound purpose is not user input.
    public function callback(Request $request,ExternalIdentities $identities,string $provider): \Illuminate\Http\RedirectResponse
    {
        $user=Auth::guard('web')->user();
        $account=$user instanceof User;
        $path=$account?'/account/sessions':'/auth/login';
        $status='failed';
        try {
            if (!$request->hasSession() || $request->query('error')!==null) { throw new AccessDeniedHttpException('Identity proof refused.'); }
            $state=$request->query('state'); $code=$request->query('code');
            if (!is_string($state)||!is_string($code)) { throw new AccessDeniedHttpException('Identity proof refused.'); }
            [$settings,$hash]=$identities->proof($request,$provider,$account?$user:null,$state,$code);
            if ($account) {
                $identities->link($request,$user,$settings,$hash); $status='linked';
            } else {
                $details=$identities->loginDetails($settings,$hash);
                $request->session()->regenerate(true);
                $request->session()->put('auth_confirmation_token',$details);
                $status='continue';
            }
        } catch (\Throwable) {
            if (!$account && $request->hasSession()) { $request->session()->forget('auth_confirmation_token'); }
        }
        return redirect($path.'?identity='.$status)->header('Referrer-Policy','no-referrer')->header('Cache-Control','no-store');
    }

    public function complete(Request $request): array
    {
        $details=$request->session()->get('auth_confirmation_token');
        if (!IdentityChallenges::secure($request) || !is_array($details) || !isset($details['nodeaevor_external_id']) || !$details['expires_at'] instanceof \Carbon\CarbonInterface || $details['expires_at']->isPast()) { throw new AccessDeniedHttpException('Identity sign-in expired.'); }
        return ['confirmation_token'=>$details['token_value']];
    }
}
