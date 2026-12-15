<?php

namespace App\Services\Auth;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

/**
 * StuMV as identity provider.
 *
 * Login and logout are plain OIDC against StuMV's realm-bound endpoints
 * ({host}/{realm}/.well-known/openid-configuration). Groups come from the claims at login;
 * their later refreshes and the committees, which are not part of the claims, are read from
 * StuMV's Directory API ({host}/api/{realm}/...). It only accepts client-credentials tokens of
 * an API client registered for the same realm - a separate client from the OIDC login client.
 */
class StumvAuthService extends OidcAuthService
{
    use CachesStumvData;

    public const DRIVER = 'stumv';

    private function realm(): string
    {
        return (string) config('stufis.realm');
    }

    #[\Override]
    public function userFromCallback(Request $request): array
    {
        // a new login always starts with current data
        Session::forget('stumv.committees');

        $user = parent::userFromCallback($request);
        $this->putStumvData('stumv.groups', parent::userGroupsRaw());
        $this->putStumvData('stumv.profile', collect());

        return $user;
    }

    /**
     * Committees of the logged-in user as ou => description. Settings compare against the
     * description (human-readable name).
     */
    #[\Override]
    public function userCommittees(): Collection
    {
        return $this->rememberStumvData('stumv.committees', function (): Collection {
            $ous = $this->fetchOfUser('committees');
            $all = $this->committeeNames();

            return $ous->mapWithKeys(fn (string $ou): array => [$ou => $all->get($ou, $ou)]);
        });
    }

    /**
     * Group cns of the logged-in user, the same values as the groups claim. Asked on every
     * page, so the profile picture is kept current here as well.
     */
    #[\Override]
    public function userGroupsRaw(): Collection
    {
        $this->refreshProfile();

        return $this->rememberStumvData('stumv.groups', fn (): Collection => $this->fetchOfUser('groups'));
    }

    /**
     * Updates the stored picture on the same schedule, it stays as it is during an outage.
     * The API has no address (OP#678), that one only comes with the login.
     */
    private function refreshProfile(): void
    {
        $this->rememberStumvData('stumv.profile', function (): Collection {
            Auth::user()->update([
                'picture_url' => $this->normalizeUrl((string) $this->requestOfUser()->throw()->json('picture')),
            ]);

            return collect();
        });
    }

    /**
     * StuMV answers 404 for a person who is no longer a member of the realm: unlike an outage
     * this means they have no memberships anymore.
     */
    private function fetchOfUser(string $resource): Collection
    {
        $response = $this->requestOfUser("/$resource");

        return $response->notFound() ? collect() : $response->throw()->collect();
    }

    private function requestOfUser(string $path = ''): Response
    {
        // the LDAP uid (preferred_username), the sub is the LDAP entryUUID
        $username = rawurlencode((string) Auth::user()->username);

        return $this->api()->get("{$this->realm()}/users/$username$path");
    }

    /**
     * All committees of the realm as ou => description.
     */
    private function committeeNames(): Collection
    {
        $committees = Cache::remember('stumv.all-committees.'.$this->realm(), now()->addMinutes(10),
            fn () => $this->api()->get("{$this->realm()}/committees")->throw()->collect()
                ->mapWithKeys(fn (array $committee): array => [
                    $committee['ou'] => $committee['description'] ?? $committee['ou'],
                ])->all()
        );

        return collect($committees);
    }

    /**
     * The groups claim carries plain group cns, a configured LDAP DN
     * (cn=ref-finanzen,ou=Groups,...) of older setups is reduced to its cn.
     */
    #[\Override]
    public function groupMapping(): Collection
    {
        return parent::groupMapping()
            ->map(fn ($group) => is_string($group) && Str::startsWith(Str::lower($group), 'cn=')
                ? Str::of($group)->after('=')->before(',')->toString()
                : $group
            );
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config('host'), '/').'/api/')
            ->withToken($this->apiToken())
            ->connectTimeout(3)
            ->timeout(5)
            ->acceptJson();
    }

    /**
     * Client-credentials token of the StuMV API client, shared by all users of this instance.
     */
    private function apiToken(): string
    {
        $cacheKey = 'stumv.api-token.'.$this->realm();

        if ($token = Cache::get($cacheKey)) {
            return $token;
        }

        $tokenUrl = rtrim((string) $this->config('base_url'), '/').'/oauth/token';
        $response = Http::asForm()
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(5)
            ->post($tokenUrl, [
                'grant_type' => 'client_credentials',
                'client_id' => $this->config('api.client_id'),
                'client_secret' => $this->config('api.client_secret'),
                'scope' => 'committees users',
            ])->throw();

        $token = (string) $response->json('access_token');
        // renew a minute early so no request runs into an expiring token
        $ttl = max((int) $response->json('expires_in', 3600) - 60, 60);
        Cache::put($cacheKey, $token, $ttl);

        return $token;
    }
}
