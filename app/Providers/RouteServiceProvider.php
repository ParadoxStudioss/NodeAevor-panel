<?php

namespace Pterodactyl\Providers;

use Illuminate\Http\Request;
use Pterodactyl\Models\Database;
use Pterodactyl\Enum\ResourceLimit;
use Illuminate\Support\Facades\Route;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\RateLimiter;
use Pterodactyl\Http\Middleware\TrimStrings;
use Pterodactyl\Http\Middleware\AdminAuthenticate;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;

class RouteServiceProvider extends ServiceProvider
{
    protected const FILE_PATH_REGEX = '/^\/api\/client\/servers\/([a-z0-9-]{36})\/files(\/?$|\/(.)*$)/i';

    /**
     * Define your route model bindings, pattern filters, etc.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        // Disable trimming string values when requesting file information — it isn't helpful
        // and messes up the ability to actually open a directory that ends with a space.
        TrimStrings::skipWhen(function (Request $request) {
            return preg_match(self::FILE_PATH_REGEX, $request->getPathInfo()) === 1;
        });

        // This is needed to make use of the "resolveRouteBinding" functionality in the
        // model. Without it you'll never trigger that logic flow thus resulting in a 404
        // error because we request databases with a HashID, and not with a normal ID.
        Route::model('database', Database::class);

        $this->routes(function () {
            Route::match(['get','post','delete'],'/mcp',\Pterodactyl\Http\Controllers\Api\McpController::class)->middleware('throttle:30,1')->name('nodeaevor.mcp');
            // Public status is stateless: no session, authentication, cookies or client API middleware.
            Route::prefix('status')->name('nodeaevor.status.')->group(function () {
                $controller = \Pterodactyl\Http\Controllers\Base\PublicStatusController::class;
                Route::get('/', [$controller, 'index'])->middleware('throttle:status.public')->name('index');
                Route::get('/embed', [$controller, 'embed'])->middleware('throttle:status.public')->name('embed');
                Route::get('/api/v1', [$controller, 'api'])->middleware('throttle:status.public')->name('api');
                Route::get('/api/v1/services/{alias}', [$controller, 'api'])->where('alias', '[a-z][a-z0-9-]{0,39}')->middleware('throttle:status.public')->name('service');
                Route::get('/incidents/{alias}', [$controller, 'incident'])->where('alias', '[a-z][a-z0-9-]{0,39}')->middleware('throttle:status.public')->name('incident');
                Route::get('/subscription', [$controller, 'subscription'])->middleware('throttle:status.public')->name('subscription');
                Route::post('/subscription/{action}', [$controller, 'subscribe'])->where('action','request|confirm|unsubscribe')->middleware('throttle:status.subscription')->name('subscribe');
                Route::any('/{invalid}', fn() => \Pterodactyl\Http\Controllers\Base\PublicStatusController::unavailable(false,404))->where('invalid','.*')->middleware('throttle:status.public');
            });

            Route::middleware('web')->group(function () {
                Route::get('/nodeaevor.webmanifest', \Pterodactyl\Http\Controllers\Base\BrandManifestController::class)->name('nodeaevor.manifest');

                Route::middleware(['auth.session', RequireTwoFactorAuthentication::class, 'throttle:6,1'])->group(function () {
                    Route::get('/nodeaevor/provision', [\Pterodactyl\Http\Controllers\Base\SelfServiceProvisionController::class, 'index'])->name('nodeaevor.self-service');
                    Route::post('/nodeaevor/provision', [\Pterodactyl\Http\Controllers\Base\SelfServiceProvisionController::class, 'store'])->name('nodeaevor.self-service.store');
                });

                Route::get('/staff/incidents', [\Pterodactyl\Http\Controllers\Admin\IncidentController::class,'index'])->middleware(['auth.session', RequireTwoFactorAuthentication::class, 'throttle:workspace.read'])->name('nodeaevor.staff.incidents');
                Route::get('/staff/incidents/export', [\Pterodactyl\Http\Controllers\Admin\IncidentController::class,'export'])->middleware(['auth.session', RequireTwoFactorAuthentication::class, 'throttle:10,1'])->name('nodeaevor.staff.incidents.export');
                Route::post('/staff/incidents', [\Pterodactyl\Http\Controllers\Admin\IncidentController::class,'change'])->middleware(['auth.session', RequireTwoFactorAuthentication::class, 'throttle:6,1'])->name('nodeaevor.staff.incidents.change');
                Route::get('/staff/monitoring', [\Pterodactyl\Http\Controllers\Admin\NodeMonitoringController::class,'index'])->middleware(['auth.session', RequireTwoFactorAuthentication::class, 'throttle:workspace.read'])->name('nodeaevor.staff.monitoring');
                Route::get('/staff/monitoring/{id}/hour', [\Pterodactyl\Http\Controllers\Admin\NodeMonitoringController::class,'hour'])->whereNumber('id')->middleware(['auth.session', RequireTwoFactorAuthentication::class, 'throttle:workspace.read'])->name('nodeaevor.staff.monitoring.hour');
                Route::get('/staff/monitoring/{id}', [\Pterodactyl\Http\Controllers\Admin\NodeMonitoringController::class,'detail'])->whereNumber('id')->middleware(['auth.session', RequireTwoFactorAuthentication::class, 'throttle:workspace.read'])->name('nodeaevor.staff.monitoring.detail');
                Route::get('/staff/infrastructure', [\Pterodactyl\Http\Controllers\Admin\InfrastructureController::class,'index'])->middleware(['auth.session', RequireTwoFactorAuthentication::class, 'throttle:workspace.read'])->name('nodeaevor.staff.infrastructure');
                Route::get('/staff/overview', \Pterodactyl\Http\Controllers\Admin\StaffOverviewController::class)->middleware(['auth.session', RequireTwoFactorAuthentication::class, 'throttle:workspace.read'])->name('nodeaevor.staff.overview');

                Route::middleware(['auth.session', RequireTwoFactorAuthentication::class])
                    ->group(base_path('routes/base.php'));

                Route::middleware(['auth.session', RequireTwoFactorAuthentication::class, AdminAuthenticate::class])
                    ->prefix('/admin')
                    ->group(base_path('routes/admin.php'));

                Route::middleware('guest')->prefix('/auth')->group(base_path('routes/auth.php'));
            });

            Route::middleware(['api', RequireTwoFactorAuthentication::class])->group(function () {
                Route::middleware(['application-api', 'throttle:api.application'])
                    ->prefix('/api/application')
                    ->scopeBindings()
                    ->group(base_path('routes/api-application.php'));

                Route::middleware(['client-api', 'throttle:api.client'])
                    ->prefix('/api/client')
                    ->scopeBindings()
                    ->group(base_path('routes/api-client.php'));
            });

            Route::get('/api/nodeaevor/v1/heartbeat', \Pterodactyl\Http\Controllers\Base\IncidentHeartbeatController::class)->middleware('throttle:30,1');

            Route::get('/api/nodeaevor/v1/metrics', [\Pterodactyl\Http\Controllers\Admin\NodeMonitoringController::class,'export'])->middleware('throttle:30,1');

            // Dedicated scoped credential API; never authenticate these credentials as legacy API keys.
            Route::get('/api/nodeaevor/v1/servers/{id}', [\Pterodactyl\Http\Controllers\Api\Client\StaffCredentialController::class, 'inspect'])
                ->whereNumber('id')->middleware('throttle:api.client');

            Route::post('/api/nodeaevor/v1/servers/{id}/power', [\Pterodactyl\Http\Controllers\Api\Client\StaffCredentialController::class, 'power'])->whereNumber('id')->middleware('throttle:6,1');

            Route::post('/api/nodeaevor/v1/enroll/{id}', \Pterodactyl\Http\Controllers\Api\Remote\NodeEnrollmentController::class)->whereNumber('id')->middleware('throttle:6,1');

            Route::middleware('daemon')
                ->prefix('/api/remote')
                ->scopeBindings()
                ->group(base_path('routes/api-remote.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('status.public', fn (Request $r) => Limit::perMinute(60)->by('public-status:'.$r->ip()));
        RateLimiter::for('status.subscription', fn (Request $r) => Limit::perMinute($r->route('action')==='request'?3:10)->by('status-subscription:'.$r->route('action').':'.$r->ip()));

        // Numeric throttles share a counter for the whole user. Give workload
        // reads and previews their own per-route counters instead.
        foreach (['read' => 240, 'interactive' => 120] as $kind => $default) {
            RateLimiter::for('workspace.' . $kind, function (Request $request) use ($kind, $default) {
                $user = $request->user();
                $budget = $user ? max(1, min(1200, (int) config('http.rate_limit.workspace_' . $kind, $default))) : 30;
                $actor = $user ? 'user:' . $user->getAuthIdentifier() : 'ip:' . $request->ip();

                return Limit::perMinute($budget)->by($actor . '|' . $request->method() . '|' . $request->route()->uri());
            });
        }

        // Authentication rate limiting. For login and checkpoint endpoints we'll apply
        // a limit of 10 requests per minute, for the forgot password endpoint apply a
        // limit of two per minute for the requester so that there is less ability to
        // trigger email spam.
        RateLimiter::for('authentication', function (Request $request) {
            if ($request->route()->named('auth.post.forgot-password')) {
                return Limit::perMinute(\Pterodactyl\Services\NodeAevor\AccountPolicy::bounded(config('nodeaevor.account.reset_requests_per_minute'), 2, 1, 10))->by('reset:'.$request->ip());
            }

            return Limit::perMinute(\Pterodactyl\Services\NodeAevor\AccountPolicy::bounded(config('nodeaevor.account.auth_requests_per_minute'), 10, 1, 60))->by('auth:'.$request->ip());
        });

        // Configure the throttles for both the application and client APIs below.
        // This is configurable per-instance in "config/http.php". By default this
        // limiter will be tied to the specific request user, and falls back to the
        // request IP if there is no request user present for the key.
        //
        // This means that an authenticated API user cannot use IP switching to get
        // around the limits.
        RateLimiter::for('api.client', function (Request $request) {
            $key = optional($request->user())->uuid ?: $request->ip();

            return Limit::perMinutes(
                config('http.rate_limit.client_period'),
                config('http.rate_limit.client')
            )->by($key);
        });

        RateLimiter::for('api.application', function (Request $request) {
            $key = optional($request->user())->uuid ?: $request->ip();

            return Limit::perMinutes(
                config('http.rate_limit.application_period'),
                config('http.rate_limit.application')
            )->by($key);
        });

        ResourceLimit::boot();
    }
}
