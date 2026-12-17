<?php

namespace App\Services\Auth;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

abstract class AuthService
{
    abstract public function prepareLogin(): Response|RedirectResponse;

    abstract public function userFromCallback(Request $request): array;

    abstract public function userCommittees(): Collection;

    abstract public function userGroupsRaw(): Collection;

    public function groupMapping(): Collection
    {
        return collect([
            'login' => 'login',
            'ref-finanzen' => 'ref-finanzen',
            'ref-finanzen-belege' => 'ref-finanzen-belege',
            'ref-finanzen-hv' => 'ref-finanzen-hv',
            'ref-finanzen-kv' => 'ref-finanzen-kv',
            'admin' => 'admin',
        ]);
    }

    public function userGroups(): Collection
    {
        // remove falsy values from raw groups like empty string, 0 and false
        // prevent permission escalation by ignoring empty mappings
        $rawGroups = $this->userGroupsRaw()->filter();
        $mapping = $this->groupMapping();

        // mapping is not supported in this AuthService
        if ($mapping->isEmpty()) {
            return $this->userGroupsRaw();
        }

        // permissions to obtain are the keys of the $mapping
        $groups = $mapping->filter(function ($groupToSearch) use ($rawGroups) {
            // groups where mapping is 'true' are given as default
            if ($groupToSearch === true) {
                return true;
            }

            // filter permissions, that are not given by provider
            return $rawGroups->containsStrict($groupToSearch);
        })->keys();

        return $groups;
    }

    /**
     * @param  string  $url  can be base64 encoded
     * @return string|null returns the decoded string or null if there is no valid url found
     */
    protected function normalizeUrl(string $url): ?string
    {
        $url_dec = base64_decode($url);

        return match (true) {
            Str::isUrl($url, ['https']) => $url,
            Str::isUrl($url_dec, ['https']) => $url_dec,
            default => null,
        };

    }

    /**
     * Address as multi-line text. Accepts the standard OIDC address claim (an object), its JSON
     * encoded form (StuMV 1) or an already formatted string.
     */
    protected function formatAddress(mixed $address): string
    {
        if (is_string($address) && str_starts_with(ltrim($address), '{')) {
            $address = json_decode($address, true) ?? $address;
        }

        if (! is_array($address)) {
            return (string) $address;
        }

        if (! empty($address['formatted'])) {
            return (string) $address['formatted'];
        }

        return collect([
            $address['street_address'] ?? null,
            trim(($address['postal_code'] ?? '').' '.($address['locality'] ?? '')),
            $address['country'] ?? null,
        ])->filter()->implode("\n");
    }

    abstract public function afterLogout();

    /**
     * Handle an out-of-band logout notification POSTed by the identity provider
     * (e.g. OIDC Back-Channel Logout). Providers that support it override this;
     * by default the endpoint behaves as if it does not exist.
     */
    public function backChannelLogout(): Response
    {
        return response('Not found', Response::HTTP_NOT_FOUND)
            ->header('Cache-Control', 'no-store');
    }
}
