<?php

$callbackUrl = rtrim((string) env('APP_URL', 'http://localhost:8000'), '/').'/auth/callback';

// names of the StuMV groups (cn) granting the StuFis permission, shared by StuMV 1 and 2
$stumvGroupMapping = [
    // true: every member of the realm may log in
    'login' => env('STUMV_GROUP_LOGIN', true),
    'ref-finanzen' => env('STUMV_GROUP_REVISION'),
    'ref-finanzen-belege' => env('STUMV_GROUP_INVOICE'),
    'ref-finanzen-kv' => env('STUMV_GROUP_KV'),
    'ref-finanzen-hv' => env('STUMV_GROUP_HV'),
    'admin' => env('STUMV_GROUP_ADMIN'),
];

return [

    // StuMV as identity provider, AUTH_PROVIDER=stumv, see App\Services\Auth\StumvAuthService
    'stumv' => [
        'host' => env('STUMV_HOST'),
        // realm bound issuer, discovery at {base_url}/.well-known/openid-configuration
        'base_url' => rtrim((string) env('STUMV_HOST'), '/').'/'.env('AUTH_REALM'),
        'client_id' => env('STUMV_CLIENT_ID'),
        'client_secret' => env('STUMV_CLIENT_SECRET'),
        'redirect' => $callbackUrl,
        'scopes' => 'openid profile email address groups',
        // where the browser lands after logout, also sent to StuMV as post_logout_redirect_uri
        // (must be registered at the StuMV OIDC client), empty falls back to the login route
        'post_logout_redirect' => env('STUMV_POST_LOGOUT_REDIRECT'),
        // when true, StuMV asks the user to confirm the logout (id_token_hint is withheld)
        'logout_confirm' => env('STUMV_LOGOUT_CONFIRM', true),
        // StuMV API client (client credentials grant) with the scopes "committees" and "users"
        'api' => [
            'client_id' => env('STUMV_API_CLIENT_ID'),
            'client_secret' => env('STUMV_API_CLIENT_SECRET'),
        ],
        // committees are fetched from the StuMV API
        'attribute-mapping' => [
            'username' => 'preferred_username',
            'name' => 'name',
            'email' => 'email',
            'picture_url' => 'picture',
            'address' => 'address',
            'groups' => 'groups',
        ],
        'group-mapping' => $stumvGroupMapping,
    ],

    // StuMV 1 (OAuth2 via Laravel Passport, no OIDC) for the transition to StuMV 2,
    // AUTH_PROVIDER=stumv-legacy, see App\Services\Auth\StumvLegacyAuthService
    'stumv-legacy' => [
        'host' => env('STUMV_HOST'),
        'client_id' => env('STUMV_CLIENT_ID'),
        'client_secret' => env('STUMV_CLIENT_SECRET'),
        'redirect' => $callbackUrl,
        'logout_path' => env('STUMV_LOGOUT_PATH', 'logout'),
        'group-mapping' => $stumvGroupMapping,
    ],

    // any OpenID Connect provider, AUTH_PROVIDER=oidc, see App\Services\Auth\OidcAuthService
    'oidc' => [
        // issuer url, discovery at {base_url}/.well-known/openid-configuration
        'base_url' => env('OIDC_PROVIDER_URL'),
        'client_id' => env('OIDC_CLIENT_ID'),
        'client_secret' => env('OIDC_CLIENT_SECRET'),
        'redirect' => $callbackUrl,
        'scopes' => env('OIDC_SCOPES', 'openid profile email'),
        // Where the browser lands after logout; also sent to the IdP as
        // post_logout_redirect_uri (must be registered on the IdP client).
        // Empty falls back to the login route.
        'post_logout_redirect' => env('OIDC_POST_LOGOUT_REDIRECT'),
        // When true (the default), the IdP is asked to show its logout-
        // confirmation prompt (id_token_hint is withheld) - so the user
        // confirms before their whole SSO session ends. Set false for a
        // seamless logout without a prompt.
        'logout_confirm' => env('OIDC_LOGOUT_CONFIRM', true),
        // claim names, defaults are the standard claims of OpenID Connect Core 1.0 section 5.1
        'attribute-mapping' => [
            'uid' => env('OIDC_ATTRIBUTE_UID', 'sub'),
            'username' => env('OIDC_ATTRIBUTE_USERNAME', 'preferred_username'),
            'name' => env('OIDC_ATTRIBUTE_NAME', 'name'),
            'email' => env('OIDC_ATTRIBUTE_EMAIL', 'email'),
            'picture_url' => env('OIDC_ATTRIBUTE_PICTURE_URL', 'picture'),
            'iban' => env('OIDC_ATTRIBUTE_IBAN', 'iban'),
            'address' => env('OIDC_ATTRIBUTE_ADDRESS', 'address'),
            'groups' => env('OIDC_ATTRIBUTE_GROUP', 'groups'),
            'committees' => env('OIDC_ATTRIBUTE_COMMITTEES', 'committees'),
        ],
        // values of the groups claim granting the StuFis permission, true grants it to everyone
        'group-mapping' => [
            'login' => env('OIDC_GROUP_LOGIN', 'login'),
            'ref-finanzen' => env('OIDC_GROUP_REVISION'),
            'ref-finanzen-belege' => env('OIDC_GROUP_INVOICE'),
            'ref-finanzen-kv' => env('OIDC_GROUP_KV'),
            'ref-finanzen-hv' => env('OIDC_GROUP_HV'),
            'admin' => env('OIDC_GROUP_ADMIN'),
        ],
    ],

];
