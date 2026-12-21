<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\{ExternalIdentities,ExternalProviders,IdentityChallenges,SessionRegistry};
use Pterodactyl\Http\Controllers\Controller;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class ExternalIdentityController extends Controller
{
    private function browser(Request $request): User
    {
        $user=$request->user();
        if (!$user instanceof User || !$request->hasSession() || !($user->currentAccessToken() instanceof TransientToken)
            || Auth::guard('web')->id()!==$user->id || !app(SessionRegistry::class)->current($request,$user)) { throw new AccessDeniedHttpException('Tracked browser authentication required.'); }
        return $user;
    }

    public function index(Request $request,ExternalProviders $providers,ExternalIdentities $identities): array
    {
        $user=$this->browser($request);
        return ['providers'=>IdentityChallenges::secure($request)&&$user->use_totp?$providers->available():[], 'identities'=>$identities->listing($user)];
    }

    public function start(Request $request,ExternalIdentities $identities,string $provider): array
    {
        $user=$this->browser($request);
        $data=$request->validate(['password'=>'required|string|max:4096']);
        app(SessionRegistry::class)->stepUp($request,$user,$data['password'],true);
        return ['url'=>$identities->start($request,$provider,$user)];
    }

    public function revoke(Request $request,ExternalIdentities $identities,string $id): \Illuminate\Http\Response
    {
        $user=$this->browser($request);
        $data=$request->validate(['password'=>'required|string|max:4096']);
        $identities->revoke($request,$user,$id,$data['password']);
        return response()->noContent();
    }
}
