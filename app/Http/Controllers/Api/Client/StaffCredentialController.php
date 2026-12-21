<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Models\User;
use Pterodactyl\Services\NodeAevor\Permissions\StaffCredentialStore;
use Pterodactyl\Services\NodeAevor\Permissions\RoleStore;
use Pterodactyl\Services\NodeAevor\SessionRegistry;

final class StaffCredentialController extends Controller
{
    private function actor(Request $request, SessionRegistry $sessions): User
    {
        abort_unless($request->isSecure() || app()->environment('testing'),403);
        $actor=$request->user();
        abort_unless($actor && $actor->use_totp && $actor->currentAccessToken() instanceof TransientToken
            && Auth::guard('web')->id() === $actor->id && $sessions->current($request,$actor),403);
        return $actor;
    }

    public function index(Request $request, SessionRegistry $sessions, StaffCredentialStore $store): \Illuminate\Http\JsonResponse
    {
        $actor=$this->actor($request,$sessions);
        return response()->json(['enabled'=>(bool)config('nodeaevor.roles.inspection_enabled'),'can_issue'=>app(RoleStore::class)->decide($actor,'api_tokens.create',[])['allowed'],'credentials'=>$store->list($actor)],200,['Cache-Control'=>'no-store']);
    }

    public function create(Request $request, SessionRegistry $sessions, StaffCredentialStore $store): \Illuminate\Http\JsonResponse
    {
        $actor=$this->actor($request,$sessions);
        $data=$request->validate(['server_id'=>'required|integer|min:1','minutes'=>'required|integer|min:1|max:1440','allowed_ip'=>'nullable|ip','password'=>'required|string|max:4096']);
        $sessions->stepUp($request,$actor,$data['password'],true);
        try { $result=$store->issue($actor,(int)$data['server_id'],(int)$data['minutes'],$data['allowed_ip']??null); }
        catch (\InvalidArgumentException $e) { throw ValidationException::withMessages(['allowed_ip'=>'Invalid IP address.']); }
        return response()->json($result,201,['Cache-Control'=>'no-store']);
    }

    public function revoke(Request $request, SessionRegistry $sessions, StaffCredentialStore $store, string $id): \Illuminate\Http\Response
    {
        $actor=$this->actor($request,$sessions);
        $data=$request->validate(['password'=>'required|string|max:4096']);
        $sessions->stepUp($request,$actor,$data['password'],true);
        $store->revoke($actor,$id);
        return response()->noContent();
    }

    public function inspect(Request $request, StaffCredentialStore $store, string $id): \Illuminate\Http\JsonResponse
    {
        abort_unless($request->isSecure() || app()->environment('testing'),403);
        $target=$store->inspect($request->bearerToken(),(int)$id,$request->ip());
        abort_unless($target,404);
        return response()->json(['id'=>(int)$target->id,'name'=>$target->name,'node_id'=>(int)$target->node_id,'location_id'=>(int)$target->location_id],200,['Cache-Control'=>'no-store']);
    }
}
