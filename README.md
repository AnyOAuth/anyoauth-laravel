# AnyOAuth for Laravel Socialite

A [Laravel Socialite](https://laravel.com/docs/socialite) driver for **AnyOAuth** — Google, GitHub
and passwordless email through one OAuth 2.0 provider. The driver uses state and PKCE S256, then
returns the verified profile as a normal Socialite user.

AnyOAuth brokers the upstream provider. Your app receives a project-scoped profile and keeps its own
session; provider tokens never reach your application.

## Install

```sh
composer require anyoauth/laravel
```

The service provider is auto-discovered. Add the driver configuration to `config/services.php`:

```php
'anyoauth' => [
    'client_id' => env('ANYOAUTH_CLIENT_ID'),
    'client_secret' => env('ANYOAUTH_CLIENT_SECRET'),
    'redirect' => env('APP_URL').'/auth/anyoauth/callback',
    'provider' => env('ANYOAUTH_PROVIDER', 'google'), // google, github or email
],
```

Set the three environment values and register the exact callback in the AnyOAuth project.

## Routes

Put these in `routes/web.php` so the session middleware is active. PKCE and state are stored in the
session.

```php
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;

Route::get('/auth/anyoauth', function () {
    return Socialite::driver('anyoauth')->redirect();
});

Route::get('/auth/anyoauth/callback', function () {
    $anyoauth = Socialite::driver('anyoauth')->user();

    // $anyoauth->getId() is the stable, project-scoped subject.
    $user = App\Models\User::updateOrCreate(
        ['anyoauth_id' => $anyoauth->getId()],
        [
            'name' => $anyoauth->getName(),
            'email' => $anyoauth->getEmail(),
            'avatar' => $anyoauth->getAvatar(),
        ],
    );

    Auth::login($user);

    return redirect('/dashboard');
});
```

To offer separate buttons, pass the provider per request:

```php
Route::get('/auth/anyoauth/{provider}', function (string $provider) {
    return Socialite::driver('anyoauth')->provider($provider)->redirect();
});
```

The callback stays the same. The driver validates the provider against `google`, `github` and
`email`.

## Profile

```php
$anyoauth->getId();        // AnyOAuth subject, stable per project
$anyoauth->getNickname();  // username, may be null
$anyoauth->getName();      // may be null
$anyoauth->getEmail();     // may be null
$anyoauth->getAvatar();    // may be null
$anyoauth->getRaw();       // full verified profile from /v1/profile
```

Use `getId()` as the account key. Do not merge accounts by email; AnyOAuth does not.

## Options

| Option | Required | Description |
|---|---|---|
| `client_id` | yes | AnyOAuth project ID. |
| `client_secret` | yes | Project secret. Keep it on the server. |
| `redirect` | yes | Exact registered callback. |
| `provider` | no | `google` (default), `github` or `email`. |
| `base_url` | no | AnyOAuth API origin. Default `https://api.anyoauth.com`. HTTP is allowed only for loopback. |
| `scopes` | no | Passed through to Socialite; AnyOAuth currently uses the profile only. |
| `guzzle` | no | Guzzle client options. |

`state` and PKCE S256 are always enabled. Session storage is required for the redirect and callback;
routes outside the `web` middleware will fail.

## Test

```sh
composer install
composer test
```

The suite covers the authorization URL, provider selection, PKCE verifier/token fields, profile
mapping and URL validation without contacting AnyOAuth.

## License

MIT
