<?php

use App\Models\User;
use App\Services\Auth\OpenIdConnectProvider;
use App\Services\Auth\StumvAuthService;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use SocialiteProviders\Manager\OAuth2\User as SocialiteUser;

uses(DatabaseTransactions::class);

beforeEach(function (): void {
    config([
        'stufis.realm' => 'demo',
        'services.stumv.host' => 'https://stumv.test/',
        'services.stumv.base_url' => 'https://stumv.test/demo',
        'services.stumv.api.client_id' => 'api-id',
        'services.stumv.api.client_secret' => 'api-secret',
    ]);
    Cache::flush();
});

function fakeStumvApi(): void
{
    Http::fake([
        'stumv.test/demo/oauth/token' => Http::response(['access_token' => 'api-token', 'expires_in' => 3600]),
        'stumv.test/api/demo/committees' => Http::response([
            ['ou' => 'stura', 'description' => 'Studierendenrat'],
            ['ou' => 'fsr-inf', 'description' => 'FSR Informatik'],
        ]),
        'stumv.test/api/demo/users/*/committees' => Http::response(['stura', 'unknown']),
    ]);
}

it('fetches the committees of a person from the StuMV directory api', function (): void {
    fakeStumvApi();
    $this->actingAs(user());

    $committees = (new StumvAuthService)->userCommittees();

    expect($committees->all())->toBe(['stura' => 'Studierendenrat', 'unknown' => 'unknown']);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://stumv.test/api/demo/users/'.rawurlencode(user()->username).'/committees'
        && $request->hasHeader('Authorization', 'Bearer api-token'));
});

it('requests the api token via client credentials and caches it', function (): void {
    fakeStumvApi();
    $this->actingAs(user());
    $service = new StumvAuthService;

    $service->userCommittees();
    session()->forget('stumv.committees');
    Cache::forget('stumv.all-committees.demo');
    $service->userCommittees();

    // 1 token + 2 x (user committees + all committees)
    Http::assertSentCount(5);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://stumv.test/demo/oauth/token'
        && $request['grant_type'] === 'client_credentials'
        && $request['client_id'] === 'api-id'
        && $request['scope'] === 'committees users');
});

it('destroys all sessions of a StuMV user on back-channel logout without sid', function (): void {
    $user = User::factory()->create(['provider' => 'stumv', 'provider_uid' => 'entry-uuid-1']);
    DB::table('sessions')->insert(['id' => 'device-a', 'user_id' => $user->id, 'payload' => base64_encode('x'), 'last_activity' => 1700000000]);

    $service = Mockery::mock(StumvAuthService::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $service->shouldReceive('verifyBackChannelLogoutToken')->andReturn(['sid' => null, 'sub' => 'entry-uuid-1']);

    expect($service->backChannelLogout()->getStatusCode())->toBe(200)
        ->and(DB::table('sessions')->where('id', 'device-a')->exists())->toBeFalse();
});

it('returns no committees and pauses before asking again if StuMV fails', function (): void {
    Http::fake(['*' => Http::response(status: 500)]);
    $this->actingAs(user());
    $service = new StumvAuthService;

    expect($service->userCommittees())->toBeEmpty()
        ->and($service->userCommittees())->toBeEmpty();
    Http::assertSentCount(1);

    $this->travel(61)->seconds();
    $service->userCommittees();
    Http::assertSentCount(2);
});

it('refreshes the committees after 15 minutes', function (): void {
    $committees = ['stura'];
    Http::fake([
        'stumv.test/demo/oauth/token' => Http::response(['access_token' => 'api-token', 'expires_in' => 3600]),
        'stumv.test/api/demo/committees' => Http::response([]),
        'stumv.test/api/demo/users/*/committees' => function () use (&$committees) {
            return Http::response($committees);
        },
    ]);
    $this->actingAs(user());
    $service = new StumvAuthService;
    $service->userCommittees();
    $committees = ['fsr-inf'];

    $this->travel(14)->minutes();
    expect($service->userCommittees()->keys()->all())->toBe(['stura']);

    $this->travel(2)->minutes();
    expect($service->userCommittees()->keys()->all())->toBe(['fsr-inf']);
});

it('maps group dns of the legacy configuration to their cn', function (): void {
    config(['services.stumv.group-mapping' => [
        'login' => true,
        'ref-finanzen' => 'cn=ref-finanzen,ou=Groups,ou=demo,ou=Communities,dc=example,dc=de',
        'ref-finanzen-hv' => 'ref-finanzen-hhv',
        'admin' => null,
    ]]);
    Http::fake([
        'stumv.test/demo/oauth/token' => Http::response(['access_token' => 'api-token', 'expires_in' => 3600]),
        'stumv.test/api/demo/users/'.user()->username => Http::response(['picture' => null]),
        'stumv.test/api/demo/users/*/groups' => Http::response(['ref-finanzen', 'something-else']),
    ]);
    $this->actingAs(user());

    expect((new StumvAuthService)->userGroups()->all())->toBe(['login', 'ref-finanzen']);
});

it('starts with the groups of the login and refreshes them from the api', function (): void {
    $socialiteUser = (new SocialiteUser)->setRaw(['sub' => 'uuid-1', 'groups' => ['ref-finanzen']])
        ->map(['id' => 'uuid-1', 'name' => 'Jane Doe', 'email' => 'jane@example.org']);
    $driver = Mockery::mock(OpenIdConnectProvider::class);
    $driver->shouldReceive('user')->andReturn($socialiteUser);
    $service = Mockery::mock(StumvAuthService::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $service->shouldReceive('driver')->andReturn($driver);

    $response = Http::response(['ref-finanzen-kv']);
    Http::fake([
        'stumv.test/demo/oauth/token' => Http::response(['access_token' => 'api-token', 'expires_in' => 3600]),
        'stumv.test/api/demo/users/'.user()->username => Http::response(['picture' => null]),
        'stumv.test/api/demo/users/*/groups' => function () use (&$response): PromiseInterface {
            return $response;
        },
    ]);
    $this->actingAs(user());

    [, $attributes] = $service->userFromCallback(request());
    // StuMV provides no iban, a stored one must not be overwritten
    expect($attributes)->not->toHaveKey('iban');
    expect($service->userGroupsRaw()->all())->toBe(['ref-finanzen']);
    Http::assertNothingSent();

    $this->travel(16)->minutes();
    expect($service->userGroupsRaw()->all())->toBe(['ref-finanzen-kv']);

    // outage: keep the last known groups
    $response = Http::response(status: 500);
    $this->travel(16)->minutes();
    expect($service->userGroupsRaw()->all())->toBe(['ref-finanzen-kv']);

    // no longer a member of the realm
    $response = Http::response(status: 404);
    $this->travel(61)->seconds();
    expect($service->userGroupsRaw())->toBeEmpty();
});

it('refreshes the profile picture and keeps it during an outage', function (): void {
    $user = user();
    $user->update(['picture_url' => 'https://stumv.test/old.webp', 'address' => 'Mainstreet 1']);
    $this->actingAs($user);
    $status = 200;
    Http::fake([
        'stumv.test/demo/oauth/token' => Http::response(['access_token' => 'api-token', 'expires_in' => 3600]),
        'stumv.test/api/demo/users/*/groups' => Http::response([]),
        'stumv.test/api/demo/users/*' => function () use (&$status) {
            return Http::response(['picture' => 'https://stumv.test/new.webp'], $status);
        },
    ]);
    $service = new StumvAuthService;

    $service->userGroupsRaw();
    expect($user->fresh())->picture_url->toBe('https://stumv.test/new.webp')->address->toBe('Mainstreet 1');

    $status = 500;
    $this->travel(16)->minutes();
    $service->userGroupsRaw();
    expect($user->fresh()->picture_url)->toBe('https://stumv.test/new.webp');
});
