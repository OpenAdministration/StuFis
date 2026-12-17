<?php

namespace App\Services\Auth;

use GuzzleHttp\RequestOptions;
use SocialiteProviders\Manager\OAuth2\AbstractProvider;
use SocialiteProviders\Manager\OAuth2\User;

/**
 * OAuth2 login against StuMV 1, which offers Laravel Passport endpoints but no OpenID Connect.
 */
class StumvLegacyProvider extends AbstractProvider
{
    public const IDENTIFIER = 'STUMV_LEGACY';

    protected $scopes = ['profile'];

    protected $scopeSeparator = ' ';

    /**
     * @return array<int, string>
     */
    public static function additionalConfigKeys(): array
    {
        return ['host'];
    }

    private function host(): string
    {
        return rtrim((string) $this->getConfig('host'), '/');
    }

    #[\Override]
    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->host().'/oauth/authorize', $state);
    }

    #[\Override]
    protected function getTokenUrl(): string
    {
        return $this->host().'/oauth/token';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->get($this->host().'/api/user', [
            RequestOptions::HEADERS => [
                'Accept' => 'application/json',
                'Authorization' => 'Bearer '.$token,
            ],
        ]);

        return (array) json_decode((string) $response->getBody(), true);
    }

    /**
     * @param  array<string, mixed>  $user
     */
    #[\Override]
    protected function mapUserToObject(array $user): User
    {
        return (new User)->setRaw($user)->map([
            // the LDAP entryUUID, the same value StuMV 2 sends as OIDC sub
            'id' => $user['id'] ?? null,
            'nickname' => $user['nickname'] ?? null,
            'name' => $user['name'] ?? null,
            'email' => $user['email'] ?? null,
        ]);
    }
}
