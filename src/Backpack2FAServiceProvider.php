<?php

namespace Renderbit\Backpack2fa;

use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;
use Renderbit\Backpack2fa\Actions\FailedTwoFactorLoginResponse;
use Renderbit\Backpack2fa\Actions\TwoFactorLoginResponse;
use Illuminate\Support\Facades\App;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse as FailedTwoFactorLoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorChallengeViewResponse as TwoFactorChallengeViewResponseContract;
use Renderbit\Backpack2fa\Http\Middleware\EnsureTwoFactorVerified;
use Renderbit\Backpack2fa\Http\Middleware\LimitAccountPasswordAttempts;
use Renderbit\Backpack2fa\Listeners\ConfirmTwoFactorSetup;
use Renderbit\Backpack2fa\Listeners\RecordRememberChoice;
use Renderbit\Backpack2fa\Responses\BackpackTwoFactorChallengeViewResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;


class Backpack2FAServiceProvider extends ServiceProvider
{
    public function boot()
    {
        // Fortify must look users up where Backpack does. Set here and not in
        // register(), because Backpack loads its own config while booting.
        // The other Fortify settings belong to the app.
        config(['fortify.guard' => backpack_guard_name()]);

        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'backpack-2fa');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'backpack-2fa');

        $this->publishes([
            __DIR__.'/../config/backpack-2fa.php' => config_path('backpack-2fa.php'),
        ], 'config');

        $this->publishes([
            __DIR__.'/../resources/views' => resource_path('views/vendor/backpack-2fa'),
        ], 'views');

        $this->publishes([
            __DIR__.'/../resources/lang' => $this->app->langPath('vendor/backpack-2fa'),
        ], 'lang');

//        Fortify::twoFactorLoginResponseUsing(TwoFactorLoginResponse::class);
        // 2FA Login Response
        App::singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);
        App::singleton(TwoFactorChallengeViewResponseContract::class, BackpackTwoFactorChallengeViewResponse::class);

        Fortify::authenticateUsing(function ($request) {
            // Only check the password. A login here would come before Fortify's 2FA check.
            $credentials = $request->only(backpack_authentication_column(), 'password');
            $provider = backpack_auth()->getProvider();
            $user = $provider->retrieveByCredentials($credentials);

            return $user && $provider->validateCredentials($user, $credentials) ? $user : null;
        });

        $router = $this->app['router'];
        $router->aliasMiddleware('twofactor', EnsureTwoFactorVerified::class);
        // Also covers Backpack's own dashboard and account routes.
        $router->pushMiddlewareToGroup(config('backpack.base.middleware_key', 'admin'), EnsureTwoFactorVerified::class);
        $router->pushMiddlewareToGroup(config('backpack.base.middleware_key', 'admin'), LimitAccountPasswordAttempts::class);

        Event::listen(ValidTwoFactorAuthenticationCodeProvided::class, ConfirmTwoFactorSetup::class);
        Event::listen(Login::class, RecordRememberChoice::class);

        // BackpackTwoFactorController limits wrong codes. An app can add a limit
        // of its own by defining the "two-factor" limiter.
        if (!RateLimiter::limiter('two-factor')) {
            RateLimiter::for('two-factor', fn () => Limit::none());
        }
    }

    public function register()
    {
        $this->mergeConfigFrom(__DIR__.'/../config/backpack-2fa.php', 'backpack-2fa');

        // Fortify's routes accept a session that has only passed the password
        // check. routes/web.php defines the ones that the package needs.
        Fortify::ignoreRoutes();

        // Not in boot(), so an app can still bind its own.
        $this->app->singleton(FailedTwoFactorLoginResponseContract::class, FailedTwoFactorLoginResponse::class);
    }
}
