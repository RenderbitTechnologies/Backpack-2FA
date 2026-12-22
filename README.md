# Backpack 2FA

**2FA integration for Laravel Backpack using Fortify**  
Provides Google 2-Factor Authentication for Backpack admin users, including QR codes, recovery codes, and a custom challenge view.

## Package Overview

This package enables secure two-factor authentication for Laravel Backpack admin users. It integrates:

- Laravel Fortify for 2FA handling.
- PragmaRX Google2FA for QR code generation.
- Seamless Backpack admin middleware and guards.
- Recovery codes and 2FA setup flow.

## Features

- Enable/disable 2FA for Backpack admin users
- Generate QR codes for Google Authenticator
- Regenerate/download recovery codes
- Customizable views for 2FA challenge
- Works with Backpack v6+ and Laravel 10+
- Full package-based implementation (no app-level Fortify modifications required)
- Optional middleware `twofactor` to protect routes

## Installation

1. Require the package via Composer:

```bash
composer require renderbit/backpack-2fa
```
2. Publish configuration and views (optional):

```bash
php artisan vendor:publish --provider="Renderbit\Backpack2fa\Backpack2FAServiceProvider" --tag=config
php artisan vendor:publish --provider="Renderbit\Backpack2fa\Backpack2FAServiceProvider" --tag=views
```

3. Check which model your admins log in with. Backpack adds a `backpack` guard that uses the model in `user_model_fqn` in `config/backpack/base.php`. By default, that is the model of the `users` provider.

If you define the guard yourself in `config/auth.php`, Backpack uses yours. Its provider must use your admin model:

```php
'guards' => [
    'backpack' => [
        'driver' => 'session',
        'provider' => 'users',
    ],
],
```

4. Publish Fortify's migrations. Skip steps 4 and 5 if your admin table already has the columns `two_factor_secret`, `two_factor_recovery_codes` and `two_factor_confirmed_at`.

```bash
php artisan vendor:publish --tag=fortify-migrations
```

This adds `..._add_two_factor_columns_to_users_table.php` to `database/migrations`. Recent Fortify versions, such as 1.45, also add `..._create_passkeys_table.php`. This package does not use passkeys, so delete that file unless your app needs it.

If your admins are not in the `users` table, see [Admins in another table](#admins-in-another-table) before you go on.

5. Add the columns:

```bash
php artisan migrate
```

6. Add Fortify's trait to your admin model, and hide the secret and the recovery codes. Without the trait, recovery codes do not work at login. Without `$hidden`, the JSON of the model includes both fields, encrypted.

```php
use Laravel\Fortify\TwoFactorAuthenticatable;

class User extends Authenticatable
{
    use TwoFactorAuthenticatable;

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];
}
```

Keep the traits and hidden fields that your model already has.

7. Clear the caches:

```bash
php artisan optimize:clear
```

8. Add the `twofactor` middleware to admin routes outside Backpack's `admin` middleware group. See [Middleware](#middleware).

9. Log in and open `/admin/two-factor` to turn on 2FA. The package adds no menu item, so link to `route('admin.twofactor.index')` where you want one.

### Admins in another table

If your admins are in a table such as `admins`, with a model such as `App\Models\Admin`:

- Set the model in `config/backpack/base.php`:

```php
'user_model_fqn' => App\Models\Admin::class,
```

- Before you run `php artisan migrate`, open the published `..._add_two_factor_columns_to_users_table.php` and change `users` to `admins` in both `Schema::table()` calls. The `admins` table must exist, or an earlier migration must create it.
- Add the trait and the hidden fields to `Admin`, not `User`.

## Routes

| Route | HTTP Method | Description |
|-------|------------|-------------|
| `/admin/two-factor` | GET | 2FA dashboard: view status, enable/disable 2FA |
| `/admin/setup-two-factor` | GET | 2FA setup: a start button, then the QR code and a field for the first code |
| `/admin/setup-two-factor` | POST | Start the 2FA setup |
| `/admin/setup-two-factor/confirm` | POST | Turn on 2FA if the code is correct |
| `/admin/two-factor/enable` | POST | Start the 2FA setup from the settings page |
| `/admin/two-factor/disable` | POST | Disable 2FA for the logged-in user |
| `/admin/two-factor/recovery-codes` | POST | Regenerate recovery codes |
| `/admin/two-factor/recovery-codes-download` | POST | Download recovery codes as a `.txt` file |
| `/two-factor/cancel` | POST | Cancel an unfinished 2FA setup |
| `/admin/two-factor-challenge` | GET | Display Fortify 2FA login challenge form |
| `/admin/two-factor-challenge` | POST | Submit Fortify 2FA login challenge form |
| `/two-factor-challenge` | POST | Same as above. The challenge view posts here |

All `/admin` routes use the guard set in `backpack.base.guard` and Backpack admin middleware automatically.

The package turns off all of Fortify's own routes (`/login`, `/user/two-factor-authentication` and so on), because they accept a session that has only passed the password check. If your app used one of them, define it in your app behind the `twofactor` middleware.

After five wrong codes, a user cannot try again for up to 15 minutes. An accepted code clears the count. To change this, set `max_attempts` and `lock_minutes` in `config/backpack-2fa.php`. To add a limit of your own, define a `two-factor` rate limiter.

The count is kept in the default cache store. If your app runs on more than one server, use a store that they share, such as Redis.

## Upgrading to 1.5

- 2FA now turns on only when the user enters a correct code on the setup page. Users stay logged in during setup, and one that they leave unfinished changes nothing.
- If your own middleware sends users to `route('two-factor.setup')`, let `two-factor.setup.store`, `two-factor.setup.confirm` and `twofactor.cancel` through as well.
- Published views: `twofactor-confirm.blade.php` replaces `twofactor-qr.blade.php`. You can delete your copy of the old one. The QR code is no longer part of `two-factor-challenge.blade.php`.
- The `user_model` setting is gone. The package uses the model of Backpack's guard.
- A user who got locked out by an unfinished setup in an older version stays locked out. Once you are sure who they are, clear `two_factor_secret`, `two_factor_recovery_codes` and `two_factor_confirmed_at` for them in the database.

## Upgrading to 1.4

- `GET /admin/setup-two-factor` no longer starts the setup. It shows a page with a button that sends a POST. Links and redirects to `route('two-factor.setup')` still work, with one more click for the user. If your own middleware sends users there, let the POST to the same URL (`two-factor.setup.store`) through as well.
- Users with 2FA enter a code once more after the upgrade.
- The session key `auth.two_factor_verified` now holds the user and a hash of their secret, not `true`. If your app sets it, call `Renderbit\Backpack2fa\TwoFactorVerification::store($request, $user)` instead.
- Fortify now uses the guard in `backpack.base.guard`. Before, it always used `backpack`.

## Upgrading to 1.3

- Published views: `/two-factor/cancel` now takes POST only. If you published the views, publish them again or change both cancel links to POST forms with `@csrf`. An old link returns a 405 error.
- The users table needs Fortify's `two_factor_confirmed_at` column. The package now sets it at the first accepted code.
- The default limit of five attempts a minute is now a 15-minute lock. A `two-factor` rate limiter that your app defines still works on top of it.

## Middleware

- `twofactor` → Ensures that users have verified 2FA before accessing protected routes.
- The package also adds it to Backpack's `admin` middleware group, so it covers Backpack's dashboard and account pages.
- Routes outside that group need `twofactor` too. A route behind only `auth:backpack` lets in a user who has entered the password but not the code. If the route is for admins, use the `admin` group, which checks the login, the admin and the code:
```php
Route::get('reports', [ReportController::class, 'index'])
    ->middleware(['web', 'admin']);
```
- If you keep `auth:backpack`, add `twofactor` after it: `['web', 'auth:backpack', 'twofactor']`. Laravel sends guests to a route named `login`. If your app has none, they get a 500 error (`Route [login] not defined`). In Laravel 11 and later, send them to Backpack's login page in `bootstrap/app.php`:
```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->redirectGuestsTo(fn () => backpack_url('login'));
})
```
- Example usage:
```php
Route::group([
    'prefix' => config('backpack.base.route_prefix', 'admin'),
    'middleware' => ['web', 'admin', 'twofactor'],
], function () {
    Route::get('dashboard', [DashboardController::class, 'index']);
});
```

## Summary - Package Installation in New Projects

- `composer require renderbit/backpack-2fa`
- Publish configs & views (optional)
- Publish Fortify's migrations, point them at your admin table and run them
- Add the trait and the hidden fields to your admin model
- Clear caches
- Add `twofactor` to admin routes outside Backpack's `admin` group

## Tests

```bash
composer install
vendor/bin/phpunit
```

GitHub Actions runs them on every pull request, on each supported PHP and Laravel version.

## License

MIT License © 2025 Renderbit Technologies
