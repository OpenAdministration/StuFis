<?php

namespace App\Services\Auth;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

/**
 * StuMV 1 as identity provider, for the transition to StuMV 2 (StumvAuthService).
 *
 * Login is plain OAuth2 against StuMV 1's Passport endpoints, profile, committees and groups
 * come from its user-token guarded API ({host}/api/...). Accounts are stored exactly like with
 * StuMV 2 (provider "stumv", LDAP entryUUID), so switching to StuMV 2 keeps them.
 */
class StumvLegacyAuthService extends AuthService
{
    use CachesStumvData;

    public const DRIVER = 'stumv-legacy';

    protected function driver(): StumvLegacyProvider
    {
        return Socialite::driver(self::DRIVER);
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return config('services.'.self::DRIVER.'.'.$key, $default);
    }

    private function realm(): string
    {
        return (string) config('stufis.realm');
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) $this->config('host'), '/').'/api/')
            ->withToken((string) session('stumv-legacy.access_token'))
            ->connectTimeout(3)
            ->timeout(5)
            ->acceptJson();
    }

    #[\Override]
    public function prepareLogin(): Response|RedirectResponse
    {
        return $this->driver()->scopes(['profile', 'committees', 'groups'])->redirect();
    }

    #[\Override]
    public function userFromCallback(Request $request): array
    {
        $user = $this->driver()->user();
        $attributes = $user->getRaw();

        // a new login always starts with current data
        Session::forget(['stumv-legacy.committees', 'stumv-legacy.groups']);
        session(['stumv-legacy.access_token' => $user->token]);

        $identifiers = [
            'provider_uid' => $user->getId(),
            'provider' => 'stumv',
        ];
        $userAttributes = [
            'name' => $user->getName(),
            'username' => $user->getNickname(),
            'email' => $user->getEmail(),
            'picture_url' => $this->normalizeUrl((string) ($attributes['picture'] ?? '')),
            'address' => $this->formatAddress($attributes['address'] ?? ''),
        ];

        // a stored iban stays untouched if StuMV provides none
        if (filled($attributes['iban'] ?? null)) {
            $userAttributes['iban'] = (string) $attributes['iban'];
        }

        return [$identifiers, $userAttributes];
    }

    /**
     * Committees of the user in this realm as ou => description.
     */
    #[\Override]
    public function userCommittees(): Collection
    {
        return $this->rememberFromApi('stumv-legacy.committees', "my/committees/{$this->realm()}");
    }

    /**
     * Group DNs of the user from StuMV 1, plus the cn of every group inside this realm, so the
     * group mapping may name a realm group by its cn or by its full DN.
     */
    #[\Override]
    public function userGroupsRaw(): Collection
    {
        $dns = $this->rememberFromApi('stumv-legacy.groups', 'my/groups')->values();
        $realmMarker = Str::lower(",ou={$this->realm()},ou=Communities,");

        $realmGroupNames = $dns
            ->filter(fn ($dn): bool => is_string($dn)
                && Str::startsWith(Str::lower($dn), 'cn=')
                && Str::contains(Str::lower($dn), $realmMarker))
            ->map(fn (string $dn): string => Str::of($dn)->after('=')->before(',')->toString());

        return $dns->merge($realmGroupNames)->unique()->values();
    }

    /**
     * StuMV 1 accounts are not bound to a realm, so "everyone may log in" means every member of
     * the realm, which StuMV 1 models as the realm's "members" group.
     */
    #[\Override]
    public function groupMapping(): Collection
    {
        return collect($this->config('group-mapping', []))
            ->map(fn ($group, string $permission) => $permission === 'login' && $group === true ? 'members' : $group);
    }

    #[\Override]
    public function afterLogout(): RedirectResponse
    {
        Session::flush();

        return redirect()->away(rtrim((string) $this->config('host'), '/').'/'.ltrim((string) $this->config('logout_path'), '/'));
    }

    private function rememberFromApi(string $sessionKey, string $path): Collection
    {
        return $this->rememberStumvData($sessionKey, fn (): Collection => $this->api()->get($path)->throw()->collect());
    }
}
