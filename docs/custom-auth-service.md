# Auth provider

## Usage

To pick your user provider change the following line in your `.env` file

```dotenv
AUTH_PROVIDER='local'
```
Supported values (since v4.0.1): 
* `stumv` for [StuMV](#stumv---studentische-mitgliederverwaltung)
* `stumv-legacy` for [StuMV 1](#stumv-1---transition-to-stumv-2), only during the transition to StuMV 2
* `oidc` for any OpenID Connect provider (see the `OIDC_*` variables in `.env.example`)
* `local` for [local](#local---for-developing-purpose-only) development only 

Implementing your own provider is pretty easy (Pull Requests are welcome!), read the [documentation](#implementing-custom-auth-provider). You can also contact us by [auth@stufis.de](mailto:auth@stufis.de) to get some help to do it yourself or a quote if you want us to do it for you.

### StuMV - "Studentische Mitgliederverwaltung"

Let's assume the following domains we will use in this example: 
* Stumv: stumv.de
* StuFis: demo.stufis.de

StuFis logs in via OpenID Connect (`socialiteproviders/openidconnect`) against the realm of your StuMV, e.g. `https://stumv.de/demo` (`AUTH_REALM=demo`). The committees of a person are fetched from the StuMV Directory API (`/api/{realm}/users/{username}/committees`).

In StuMV, as realm admin, create two clients:

* an **OIDC client** (Settings > OIDC clients) with the redirect uri `https://demo.stufis.de/auth/callback` and, optionally, the back-channel logout uri `https://demo.stufis.de/auth/backchannel-logout` (needs the `database` session driver, the default)
* an **API client** (Settings > API clients) with the scopes `committees` and `users`

Then you need to provide the following variables in your StuFis `.env` file: 

```dotenv
AUTH_PROVIDER=stumv
AUTH_REALM=demo
# the OIDC client id and secret, created in StuMV under {realm} > Settings > OIDC clients
# redirect uri to register there: https://demo.stufis.de/auth/callback
STUMV_CLIENT_ID=<your-client-id-goes-here>
STUMV_CLIENT_SECRET=<your-secret-goes-here>
# the API client id and secret, created in StuMV under {realm} > Settings > API clients
# needs the scopes "committees" and "users", used to fetch the committees of a person
STUMV_API_CLIENT_ID=<your-api-client-id-goes-here>
STUMV_API_CLIENT_SECRET=<your-api-secret-goes-here>
# stumv host url including http(s), the realm is taken from AUTH_REALM
STUMV_HOST=https://stumv.de/
# optional, where the browser lands after logout, defaults to the login route
# has to be registered as post logout redirect uri at the StuMV OIDC client
STUMV_POST_LOGOUT_REDIRECT=
# whether StuMV asks "really log out?" (id_token_hint is withheld), default true
STUMV_LOGOUT_CONFIRM=true
# names (cn) of the StuMV groups of your realm, all empty groups will not be re-mapped
# equivalent to login stufis group, true: every member of the realm may log in
STUMV_GROUP_LOGIN=true
# equivalent to ref-finanzen stufis group
STUMV_GROUP_REVISION=ref-finanzen
# equivalent to ref-finanzen-hv stufis group
STUMV_GROUP_HV=ref-finanzen-hhv
# equivalent to ref-finanzen-kv stufis group
STUMV_GROUP_KV=ref-finanzen-kv
# equivalent to ref-finanzen-belege stufis group
STUMV_GROUP_INVOICE=ref-finanzen-belege
# leave empty for production, equivalent to admin stufis group
STUMV_GROUP_ADMIN=
```

For the meaning of the group permissions see [Group Memberships](#group-memberships) below

### StuMV 1 - transition to StuMV 2

As long as your StuMV still runs version 1 (OAuth2 only, no OpenID Connect), use `AUTH_PROVIDER=stumv-legacy`. StuFis logs in with an OAuth client of StuMV 1 (redirect uri `https://demo.stufis.de/auth/callback`) and reads profile, committees and groups from its API (`/api/user`, `/api/my/committees/{realm}`, `/api/my/groups`).

```dotenv
AUTH_PROVIDER=stumv-legacy
AUTH_REALM=demo
STUMV_CLIENT_ID=<your-stumv-1-client-id>
STUMV_CLIENT_SECRET=<your-stumv-1-secret>
STUMV_HOST=https://stumv.de/
# optional, default: logout
STUMV_LOGOUT_PATH=logout
```

The `STUMV_GROUP_*` variables are the same as for StuMV 2: a group cn of your realm (`ref-finanzen`) or its full LDAP DN. Groups of other realms never grant a permission. As StuMV 1 accounts are not bound to a realm, `STUMV_GROUP_LOGIN=true` lets every member of the realm's `members` group log in, not every StuMV account.

Accounts are stored like with StuMV 2, so switching to `AUTH_PROVIDER=stumv` later keeps them: register the new clients in StuMV 2, set the variables above and change `AUTH_PROVIDER`. Single logout (back-channel logout) is only available with StuMV 2.


### Local - for developing purpose only

It's pretty simple. There is only 1 value:  

```dotenv
# picks a known from database, best use LocalSeeder at db migration
# predefined usernames: user, hhv, kv
LOCAL_USERNAME=user
```

The 3 predefined users `user`, `hhv` and `kv` have also some sensible default groups and committees. All other users have none.

## Implementing Custom Auth Provider
So far (since v4.0.1) there are 3 AuthServices pre-implemented providers which have First-Party Support:
* LocalAuthService (for local development only)
* OidcAuthService (any OpenID Connect provider, groups and committees from claims)
* StumvAuthService (extends OidcAuthService, committees via the StuMV API)
* StumvLegacyAuthService (StuMV 1, OAuth2 and its API, for the transition to StuMV 2)

To implement and use your own provider you need the following:
* included php library for your tech stack (ldap,saml,...) in composer.json
* your own XxxAuthService File in `app/Services/Auth/` which extends `AuthService`
* your custom config in `config/services.php` to be able to use the given env file variables
* A registration of your class in `app/Providers/AuthServiceProvider`

After that your Implementation you are ready to go! Please note: because of the nature of the AGPL Licence you are obligated to offer the written code for commit / pull request. Please do so! We would like to receive your implementations!

### General hints before you start
Your Auth Provider has to provide the following infos: 

* User specific info:
  * name, username, email, committee-memberships, group-memberships
  * so far optional: picture, iban, address

If your identity provider speaks OpenID Connect, `AUTH_PROVIDER=oidc` should be enough. If some information is not part of the claims, extend `OidcAuthService` like `StumvAuthService` does: it gets user, groups and logout via OIDC and only overrides how the committees are fetched (client-credentials guarded API calls). 

Important: Do not change the Namespace of the new AuthService, otherwise the autodiscovery in `AuthServiceProvider` will fail. 
### Group Memberships
StuFis expects the following groups to be used: 
* login 
  * checked if user is allowed to log-in
* ref-finanzen 
  * checked if sensitive data should be abbreviated
* ref-finanzen-hv 
  * needs: ref-finanzen as well 
  * permissions of a Budget Officer (German: Haushaltsverantwortliche*r)
* ref-finanzen-kv 
  * needs: ref-finanzen as well
  * permissions of a Cash Officer (German: Kassenverantwortliche*r)
* ref-finanzen-belege 
  * can: mark paper documents as recieved
  * recommended to give at least to Budget and Cash Officer
* admin
  * can: everything
  * do not use in production, there should not be a person with that much power

## Debugging

The routes 
```php
Route::get('auth/login', [\App\Http\Controllers\AuthController::class, 'login'])->name('login');
Route::get('auth/logout', [\App\Http\Controllers\AuthController::class, 'logout'])->name('logout');
Route::get('auth/callback', [\App\Http\Controllers\AuthController::class, 'callback'])->name('login.callback');
```
Are defined in `routes/web.php`

The used Controller is `app/Http/Controllers/AuthController.php` which uses the given `app/Services/Auth/AuthService.php`
