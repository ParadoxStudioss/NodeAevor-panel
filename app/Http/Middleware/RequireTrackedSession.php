<?php

namespace Pterodactyl\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Pterodactyl\Services\NodeAevor\SessionRegistry;

final class RequireTrackedSession
{
    public function __construct(private SessionRegistry $sessions) {}

    public function handle(Request $request, \Closure $next): mixed
    {
        if (!$this->sessions->enabled() || !$request->hasSession()) { return $next($request); }
        if (!app()->environment('testing') && (!$request->isSecure() || config('session.secure') !== true)) {
            abort(403, 'Tracked sessions require HTTPS and secure cookies.');
        }
        $guard = Auth::guard('web');
        $user = $guard->user();
        if (!$user || $this->sessions->current($request, $user, true)) { return $next($request); }
        $guard->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['errors' => [['detail' => 'Browser session expired. Sign in again.']]], 401)
            : redirect()->route('auth.login');
    }
}
