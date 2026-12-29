<?php

namespace Pterodactyl\Http\Controllers\Api\Client;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\TransientToken;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\Services\NodeAevor\SecurityEventLog;
use Pterodactyl\Services\NodeAevor\SessionRegistry;
use Pterodactyl\Services\NodeAevor\TrustedDevices;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class SessionController extends Controller
{
    private function browserUser(Request $request): \Pterodactyl\Models\User
    {
        $user = $request->user();
        if (!$request->hasSession() || !$user || !($user->currentAccessToken() instanceof TransientToken)
            || Auth::guard('web')->id() !== $user->id) {
            throw new AccessDeniedHttpException('Browser authentication required.');
        }
        return $user;
    }

    public function index(Request $request, SessionRegistry $sessions): array
    {
        $user = $this->browserUser($request);
        $devices = app(TrustedDevices::class);

        return [
            'enabled' => $sessions->enabled(),
            'sessions' => $sessions->enabled() ? $sessions->list($request, $user) : [],
            'events' => $sessions->enabled() ? SecurityEventLog::history($user->id) : [],
            'devices_enabled' => $devices->enabled(),
            'device_management' => $devices->managementStatus($request, $user),
            'devices' => $devices->list($request, $user),
        ];
    }

    public function enrollDevice(Request $request, \Pterodactyl\Services\NodeAevor\TrustedDevices $devices): \Illuminate\Http\Response
    {
        $user=$this->browserUser($request);
        $data=$request->validate(['password'=>'required|string|max:4096']);
        $devices->enroll($request,$user,$data['password']);
        return response()->noContent();
    }

    public function revokeDevice(Request $request, \Pterodactyl\Services\NodeAevor\TrustedDevices $devices, string $id): \Illuminate\Http\Response
    {
        $user=$this->browserUser($request);
        $data=$request->validate(['password'=>'required|string|max:4096']);
        $devices->revoke($request,$user,$id,$data['password']);
        return response()->noContent();
    }

    public function revoke(Request $request, SessionRegistry $sessions, string $id): \Illuminate\Http\Response
    {
        $user = $this->browserUser($request);
        $data = $request->validate(['password' => 'required|string|max:4096']);
        $sessions->revokeOther($request, $user, $id, $data['password']);
        return response()->noContent();
    }
}
