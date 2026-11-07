<?php

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VersionChangeNotification;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Two\InvalidStateException;
use Spatie\Csp\AddCspHeaders;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));
            Route::middleware('web')
                ->group(base_path('routes/web.php'));

            // Auth routes apply their own middleware (see routes/auth.php):
            // browser flows use the web group, Back-Channel Logout is stateless.
            Route::group([], base_path('routes/auth.php'));

            if (config('stufis.features') === 'dev') {
                Route::middleware('web')
                    ->group(base_path('routes/web-dev.php'));
                Route::middleware('web')
                    ->group(base_path('routes/web-preview.php'));
            }

            if (config('stufis.features') === 'preview') {
                Route::middleware('web')
                    ->group(base_path('routes/web-preview.php'));
            }

            if (App::hasDebugModeEnabled()) {
                Route::middleware('web')
                    ->group(base_path('routes/web-debug.php'));
            }

            // has to be last because there is a catch-all inside
            Route::middleware('web')
                ->withoutMiddleware(PreventRequestForgery::class)
                ->group(base_path('routes/legacy.php'));
        }
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectUsersTo('/');

        $middleware->throttleApi();

        $middleware->alias([
            'auth' => Authenticate::class,
        ]);
        $middleware->appendToGroup('web', VersionChangeNotification::class);
        $middleware->append(SecurityHeaders::class);

        // Content-Security-Policy in REPORT-ONLY mode (see config/csp.php). Emits a
        // Content-Security-Policy-Report-Only header so violations are reported without
        // blocking anything. Revisit enforcing a real policy in 4.5.0.
        $middleware->appendToGroup('web', AddCspHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A stale or lost OAuth state on the Socialite callback (expired login, back button,
        // reused callback URL, dropped session cookie) throws InvalidStateException. It's a
        // user-flow condition, not a server error: don't log it as ERROR, and restart the
        // login (which mints a fresh state) instead of returning a 500.
        $exceptions->dontReport(InvalidStateException::class);
        $exceptions->renderable(
            fn (InvalidStateException $e) => to_route('login')
        );
    })->create();
