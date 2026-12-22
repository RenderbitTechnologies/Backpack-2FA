<?php

use Illuminate\Support\Facades\Route;
use Renderbit\Backpack2fa\Http\Controllers\BackpackTwoFactorController;
use Renderbit\Backpack2fa\Http\Controllers\TwoFactorProfileController;

$prefix = config('backpack.base.route_prefix', 'admin');
$middleware = array_merge(
    (array) config('backpack.base.web_middleware', 'web'),
    (array) config('backpack.base.middleware_key', 'admin'),
    ['twofactor'] // your 2FA middleware
);

// Routes that require a logged-in Backpack admin
Route::group([
    'prefix' => $prefix,
    'middleware' => $middleware,
], function () {
    Route::get('two-factor', [TwoFactorProfileController::class, 'index'])->name('admin.twofactor.index');
    Route::post('two-factor/enable', [TwoFactorProfileController::class, 'startSetup'])->name('admin.twofactor.enable');
    Route::post('two-factor/disable', [TwoFactorProfileController::class, 'disable'])->name('admin.twofactor.disable');
    Route::post('two-factor/recovery-codes', [TwoFactorProfileController::class, 'regenerateRecoveryCodes'])->name('admin.twofactor.recovery');
    Route::post('two-factor/recovery-codes-download', [TwoFactorProfileController::class, 'downloadRecoveryCodes'])->name('admin.twofactor.download');
    Route::get('setup-two-factor', [TwoFactorProfileController::class, 'showSetup'])->name('two-factor.setup');
    Route::post('setup-two-factor', [TwoFactorProfileController::class, 'startSetup'])->name('two-factor.setup.store');
    Route::post('setup-two-factor/confirm', [TwoFactorProfileController::class, 'confirmSetup'])->name('two-factor.setup.confirm');
});

// The old paths, for apps with published views. They are not under the admin
// prefix, so a route of the app can replace them. They come before the routes
// below, which must win when the prefix is empty and the paths are the same.
Route::group([
    'middleware' => config('backpack.base.web_middleware', 'web'),
], function () {
    Route::post('two-factor/cancel', [TwoFactorProfileController::class, 'cancelSetup']);
    Route::post('two-factor-challenge', [BackpackTwoFactorController::class, 'store'])->middleware('throttle:two-factor')->name('two-factor.login.store');
});

// Fortify’s login challenge routes also need the Backpack guard and web middleware
Route::group([
    'prefix' => $prefix,
    'middleware' => config('backpack.base.web_middleware', 'web'),
], function () {
    // Only drops the unfinished setup from the session.
    Route::post('two-factor/cancel', [TwoFactorProfileController::class, 'cancelSetup'])->name('twofactor.cancel');
    Route::get('two-factor-challenge', [BackpackTwoFactorController::class, 'create'])->name('two-factor.login');
    Route::post('two-factor-challenge', [BackpackTwoFactorController::class, 'store'])->middleware('throttle:two-factor')->name('two-factor.store');
});
