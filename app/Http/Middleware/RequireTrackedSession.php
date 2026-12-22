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
        if (!app()->environment('testing')) {
            if (!$request->isSecure()) {
                return $this->forbidden($request, 'Open the Panel using its HTTPS address. Tracked sessions require HTTPS.');
            }
            if (config('session.secure') !== true) {
                return $this->forbidden($request, 'Tracked sessions require secure cookies. Set SESSION_SECURE_COOKIE=true and clear the Panel configuration cache.');
            }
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

    private function forbidden(Request $request, string $message): mixed
    {
        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['errors' => [['detail' => $message]]], 403)
            : response($message, 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
