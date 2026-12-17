<?php

namespace Tests\Pest\Auth;

use App\Services\Auth\OidcAuthService;
use App\Services\Auth\OpenIdConnectProvider;
use Illuminate\Http\RedirectResponse;
use InvalidArgumentException;

/**
 * OidcAuthService whose socialite driver is a mock; building the end_session URL itself is
 * done (and tested) by socialiteproviders/openidconnect.
 */
function serviceWithLogoutDriver(\Closure $expectLogout, array $config = []): OidcAuthService
{
    config(array_merge([
        'services.oidc.post_logout_redirect' => null,
        'services.oidc.logout_confirm' => false,
    ], $config));

    $driver = \Mockery::mock(OpenIdConnectProvider::class);
    $expectLogout($driver->shouldReceive('logout'));

    $service = \Mockery::mock(OidcAuthService::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $service->shouldReceive('driver')->andReturn($driver);

    session(['oidc.id_token' => 'THE_ID_TOKEN']);

    return $service;
}

it('redirects to the IdP end_session_endpoint with id_token_hint and the login route', function (): void {
    $service = serviceWithLogoutDriver(fn ($logout) => $logout->once()
        ->with('THE_ID_TOKEN', route('login'))
        ->andReturn(new RedirectResponse('https://idp.example/logout?id_token_hint=THE_ID_TOKEN')));

    expect($service->afterLogout()->getTargetUrl())->toStartWith('https://idp.example/logout?')
        ->and(session()->has('oidc.id_token'))->toBeFalse();
});

it('uses the configured post-logout redirect target when set', function (): void {
    $service = serviceWithLogoutDriver(
        fn ($logout) => $logout->once()->with('THE_ID_TOKEN', 'https://stufis.example/bye')
            ->andReturn(new RedirectResponse('https://idp.example/logout')),
        ['services.oidc.post_logout_redirect' => 'https://stufis.example/bye'],
    );

    $service->afterLogout();
});

it('omits id_token_hint when logout confirmation is requested', function (): void {
    $service = serviceWithLogoutDriver(
        fn ($logout) => $logout->once()->with(null, route('login'))
            ->andReturn(new RedirectResponse('https://idp.example/logout?client_id=stufis-client')),
        ['services.oidc.logout_confirm' => true],
    );

    $service->afterLogout();
});

it('falls back to a local redirect when the IdP advertises no logout endpoint', function (): void {
    $service = serviceWithLogoutDriver(fn ($logout) => $logout
        ->andThrow(new InvalidArgumentException('Provider does not advertise an end_session_endpoint.')));

    expect($service->afterLogout()->getTargetUrl())->toBe(route('login'));
});
