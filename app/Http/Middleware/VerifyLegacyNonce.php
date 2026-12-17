<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CSRF protection for the legacy routes, which run without Laravel's PreventRequestForgery
 * because the legacy forms post the session token as `nonce` instead of `_token`. Every
 * state-changing request must carry the session's CSRF token as `nonce`, `_token` or an
 * X-CSRF-TOKEN header. Before this, only the legacy `rest/*` handler checked the nonce; the
 * FinTS, HHP-import and delete endpoints accepted cross-site posts.
 */
class VerifyLegacyNonce
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $sessionToken = $request->session()->token();
        $requestToken = $request->input('nonce') ?? $request->input('_token') ?? $request->header('X-CSRF-TOKEN');

        abort_unless(
            is_string($sessionToken) && is_string($requestToken) && hash_equals($sessionToken, $requestToken),
            419,
            'CSRF token mismatch.'
        );

        return $next($request);
    }
}
