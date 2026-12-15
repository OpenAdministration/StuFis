<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Laravel\Socialite\Facades\Socialite;

/**
 * Generic OpenID Connect identity provider via socialiteproviders/openidconnect.
 *
 * User attributes, groups and committees are read from the id_token and userinfo claims,
 * see services.oidc.attribute-mapping. Supports RP-initiated and back-channel logout.
 */
class OidcAuthService extends AuthService
{
    /**
     * Socialite driver, its config lives in services.{driver}
     */
    public const DRIVER = 'oidc';

    /**
     * stored as users.provider, together with the uid claim it identifies a user
     */
    protected function providerName(): string
    {
        return static::DRIVER;
    }

    protected function driver(): OpenIdConnectProvider
    {
        return Socialite::driver(static::DRIVER);
    }

    protected function config(string $key, mixed $default = null): mixed
    {
        return config('services.'.static::DRIVER.'.'.$key, $default);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    protected function claim(array $claims, string $attribute, mixed $default = null): mixed
    {
        $claimName = $this->config('attribute-mapping.'.$attribute);

        return $claimName ? ($claims[$claimName] ?? $default) : $default;
    }

    #[\Override]
    public function prepareLogin(): Response|RedirectResponse
    {
        return $this->driver()->redirect();
    }

    #[\Override]
    public function userFromCallback(Request $request): array
    {
        $user = $this->driver()->user();
        $claims = $user->getRaw();

        session([
            // the OIDC session id, mirrored into the sessions table by OidcDatabaseSessionHandler
            // so back-channel logout can destroy exactly this session
            'oidc.sid' => $claims['sid'] ?? null,
            // used as id_token_hint for RP-initiated logout
            'oidc.id_token' => $user->accessTokenResponseBody['id_token'] ?? null,
            'oidc.groups-raw' => $this->claim($claims, 'groups', []),
            'oidc.committees' => $this->claim($claims, 'committees', []),
        ]);

        $identifiers = [
            // sub by default, configurable to keep matching users of former setups
            'provider_uid' => (string) $this->claim($claims, 'uid', $user->getId()),
            'provider' => $this->providerName(),
        ];
        $userAttributes = [
            'name' => $this->claim($claims, 'name', $user->getName()),
            'username' => $this->claim($claims, 'username', $user->getNickname()),
            'email' => $this->claim($claims, 'email', $user->getEmail()),
            'picture_url' => $this->normalizeUrl((string) $this->claim($claims, 'picture_url', '')),
            'address' => $this->formatAddress($this->claim($claims, 'address', '')),
        ];

        // a stored iban stays untouched if the IdP provides none (StuMV never does)
        if (filled($iban = $this->claim($claims, 'iban'))) {
            $userAttributes['iban'] = (string) $iban;
        }

        return [$identifiers, $userAttributes];
    }

    #[\Override]
    public function userCommittees(): Collection
    {
        return collect(session('oidc.committees', []));
    }

    #[\Override]
    public function userGroupsRaw(): Collection
    {
        return collect(session('oidc.groups-raw', []));
    }

    #[\Override]
    public function groupMapping(): Collection
    {
        return collect($this->config('group-mapping', []));
    }

    /**
     * Handle an OIDC Back-Channel Logout notification: verify the `logout_token`
     * the IdP POSTed and destroy the local session(s) it targets.
     *
     * Returns a plain response (never throws / redirects) per the Back-Channel
     * Logout 1.0 spec: 200 on success, 400 on an invalid token.
     */
    #[\Override]
    public function backChannelLogout(): Response
    {
        try {
            ['sid' => $sid, 'sub' => $sub] = $this->verifyBackChannelLogoutToken();
        } catch (\Throwable $e) {
            \Log::warning('OIDC back-channel logout rejected: '.$e->getMessage());

            return response('Invalid logout token', Response::HTTP_BAD_REQUEST)
                ->header('Cache-Control', 'no-store');
        }

        $this->destroySessions($sid, $sub);

        return response('', Response::HTTP_OK)->header('Cache-Control', 'no-store');
    }

    /**
     * Verify the `logout_token` and return the session identifiers it targets.
     *
     * socialiteproviders/openidconnect verifies the signature against the IdP's JWKS and the
     * claims per the Back-Channel Logout spec (events claim, no nonce, iss/aud, sub and/or
     * sid, jti replay). Either identifier may be null.
     *
     * @return array{sid: ?string, sub: ?string}
     */
    protected function verifyBackChannelLogoutToken(): array
    {
        $claims = $this->driver()->verifyLogoutToken((string) request()->input('logout_token'));

        return [
            'sid' => $claims['sid'] ?? null,
            'sub' => $claims['sub'] ?? null,
        ];
    }

    /**
     * Destroy the local session(s) the logout token targets.
     *
     * A `sid` identifies one specific session (the IdP sends one token per live
     * session), so it's the precise, preferred key. Only when no `sid` is given
     * do we fall back to `sub` and log out every session for that user, as the
     * spec allows.
     */
    protected function destroySessions(?string $sid, ?string $sub): void
    {
        $table = config('session.table', 'sessions');

        if (! in_array($sid, [null, '', '0'], true)) {
            DB::table($table)->where('oidc_sid', $sid)->delete();

            return;
        }

        if (! in_array($sub, [null, '', '0'], true)) {
            $userId = User::query()
                ->where('provider', $this->providerName())
                ->where('provider_uid', $sub)
                ->value('id');

            if ($userId !== null) {
                DB::table($table)->where('user_id', $userId)->delete();
            }
        }
    }

    /**
     * RP-initiated logout at the IdP (which also ends the SSO session), falls back to a
     * local redirect if the IdP advertises no end_session_endpoint or can't be reached.
     */
    #[\Override]
    public function afterLogout(): RedirectResponse
    {
        // Read the id_token before flushing so it can be used as id_token_hint.
        $idToken = session('oidc.id_token');

        Session::flush();

        $target = $this->config('post_logout_redirect') ?: route('login');

        // id_token_hint lets the IdP identify the session and skip its "really log out?"
        // prompt. When logout_confirm is set it is omitted so the IdP asks the user; the
        // client_id is always sent so the IdP can validate the post_logout_redirect_uri.
        $idTokenHint = $this->config('logout_confirm') ? null : $idToken;

        try {
            return $this->driver()->logout($idTokenHint, $target);
        } catch (\Throwable $e) {
            \Log::warning('OIDC RP-initiated logout not possible: '.$e->getMessage());

            return redirect()->away($target);
        }
    }
}
