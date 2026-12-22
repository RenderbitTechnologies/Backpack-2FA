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

3. Verify your backpack guard is set in `config/auth.php`:

```php
'guards' => [
    'backpack' => [
        'driver' => 'session',
        'provider' => 'users',
    ],
],
```

4. Add the `TwoFactorAuthenticatable` trait from `Laravel\Fortify\TwoFactorAuthenticatable` to your authenticable model.

5. Clear config cache:

```bash
php artisan config:clear
php artisan cache:clear
php artisan optimize:clear
```

## Routes

| Route | HTTP Method | Description |
|-------|------------|-------------|
| `/admin/two-factor` | GET | 2FA dashboard: view status, enable/disable 2FA |
| `/admin/setup-two-factor` | GET | Page with a button that starts the 2FA setup |
| `/admin/setup-two-factor` | POST | Start the 2FA setup and show the QR code |
| `/admin/two-factor/enable` | POST | Enable 2FA for the logged-in user |
| `/admin/two-factor/disable` | POST | Disable 2FA for the logged-in user |
| `/admin/two-factor/recovery-codes` | POST | Regenerate recovery codes |
| `/admin/two-factor/recovery-codes-download` | POST | Download recovery codes as a `.txt` file |
| `/two-factor/cancel` | POST | Cancel a 2FA setup that the same session started and did not finish |
| `/admin/two-factor-challenge` | GET | Display Fortify 2FA login challenge form |
| `/admin/two-factor-challenge` | POST | Submit Fortify 2FA login challenge form |
| `/two-factor-challenge` | POST | Same as above. The challenge view posts here |

All `/admin` routes use the guard set in `backpack.base.guard` and Backpack admin middleware automatically.

The package turns off all of Fortify's own routes (`/login`, `/user/two-factor-authentication` and so on), because they accept a session that has only passed the password check. If your app used one of them, define it in your app behind the `twofactor` middleware.

After five wrong codes, a user cannot try again for up to 15 minutes. An accepted code clears the count. To change this, set `max_attempts` and `lock_minutes` in `config/backpack-2fa.php`. To add a limit of your own, define a `two-factor` rate limiter.

The count is kept in the default cache store. If your app runs on more than one server, use a store that they share, such as Redis.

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
- Publish configs & views
- Clear caches
- Done — routes, controllers, and middleware are ready out-of-the-box.

## Tests

```bash
composer install
vendor/bin/phpunit
```

## License

MIT License © 2025 Renderbit Technologies
