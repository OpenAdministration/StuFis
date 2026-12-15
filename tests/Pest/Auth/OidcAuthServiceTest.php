<?php

use App\Services\Auth\OidcAuthService;
use App\Services\Auth\OpenIdConnectProvider;
use SocialiteProviders\Manager\OAuth2\User as SocialiteUser;

/**
 * OidcAuthService with a mocked socialite driver
 */
function oidcService(OpenIdConnectProvider $driver): OidcAuthService
{
    $service = Mockery::mock(OidcAuthService::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $service->shouldReceive('driver')->andReturn($driver);

    return $service;
}

it('maps the standard claims to the user', function (): void {
    $socialiteUser = (new SocialiteUser)->setRaw([
        'sub' => 'uuid-1',
        'sid' => 'session-1',
        'preferred_username' => 'jdoe',
        'name' => 'Jane Doe',
        'email' => 'jane@example.org',
        'picture' => 'https://idp.example.org/jane.webp',
        'address' => ['street_address' => 'Mainstreet 1', 'postal_code' => '12345', 'locality' => 'Town'],
        'groups' => ['login', 'ref-finanzen'],
        'committees' => ['Students Council'],
    ])->map(['id' => 'uuid-1', 'name' => 'Jane Doe', 'email' => 'jane@example.org']);
    $socialiteUser->setAccessTokenResponseBody(['id_token' => 'id-token']);

    $driver = Mockery::mock(OpenIdConnectProvider::class);
    $driver->shouldReceive('user')->andReturn($socialiteUser);

    [$identifiers, $attributes] = oidcService($driver)->userFromCallback(request());

    expect($identifiers)->toBe(['provider_uid' => 'uuid-1', 'provider' => 'oidc'])
        ->and($attributes)->toMatchArray([
            'name' => 'Jane Doe',
            'username' => 'jdoe',
            'email' => 'jane@example.org',
            'picture_url' => 'https://idp.example.org/jane.webp',
            'address' => "Mainstreet 1\n12345 Town",
        ])
        ->and(session('oidc.sid'))->toBe('session-1')
        ->and(session('oidc.id_token'))->toBe('id-token')
        ->and(session('oidc.groups-raw'))->toBe(['login', 'ref-finanzen'])
        ->and(session('oidc.committees'))->toBe(['Students Council']);
});

it('takes over the iban only if the provider sends one', function (array $claims, ?string $expected): void {
    $socialiteUser = (new SocialiteUser)->setRaw(['sub' => 'uuid-1', ...$claims])->map(['id' => 'uuid-1']);
    $driver = Mockery::mock(OpenIdConnectProvider::class);
    $driver->shouldReceive('user')->andReturn($socialiteUser);

    [, $attributes] = oidcService($driver)->userFromCallback(request());

    expect(array_key_exists('iban', $attributes))->toBe($expected !== null)
        ->and($attributes['iban'] ?? null)->toBe($expected);
})->with([
    'sent' => [['iban' => 'DE02500105170137075030'], 'DE02500105170137075030'],
    'empty' => [['iban' => ''], null],
    'missing' => [[], null],
]);

it('verifies the logout token of the request with the socialite driver', function (): void {
    $driver = Mockery::mock(OpenIdConnectProvider::class);
    $driver->shouldReceive('verifyLogoutToken')->once()->with('the-token')->andReturn(['sub' => 'uuid-1', 'sid' => 'session-1']);
    request()->merge(['logout_token' => 'the-token']);

    expect(oidcService($driver)->backChannelLogout()->getStatusCode())->toBe(200);
});
