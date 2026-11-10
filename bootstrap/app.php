<?php

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VersionChangeNotification;
use framework\file\FileHandler;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Request;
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

        // Receipt uploads in the legacy Abrechnung: a body over post_max_size arrives empty (CSRF token included), so it has to be answered
        // before any form logic. The legacy forms post via AJAX and show `msg` in their dialog;
        // everything else falls through to errors/413 (OP#602).
        $exceptions->renderable(
            fn (PostTooLargeException $e, Request $request) => $request->ajax()
                ? response()->json([
                    'success' => false,
                    'title' => __('errors.upload.title'),
                    'msg' => __('errors.upload.request-too-large', [
                        'size' => FileHandler::formatFilesize(FileHandler::maxRequestSize()),
                    ]),
                    'reload' => false,
                ], 413)
                : null
        );
    })->create();
