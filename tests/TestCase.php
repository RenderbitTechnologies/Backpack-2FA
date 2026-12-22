<?php

namespace Renderbit\Backpack2fa\Tests;

use Backpack\Basset\BassetServiceProvider;
use Backpack\CRUD\BackpackServiceProvider;
use Creativeorange\Gravatar\GravatarServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\FortifyServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Prologue\Alerts\AlertsServiceProvider;
use Renderbit\Backpack2fa\Backpack2FAServiceProvider;
use Renderbit\Backpack2fa\Tests\Fixtures\CheckIfAdmin;
use Renderbit\Backpack2fa\Tests\Fixtures\ThemeServiceProvider;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // Static, so it would carry over from the test before.
        Fortify::$registersRoutes = true;

        parent::setUp();

        // Backpack pages download their CDN assets the first time they render.
        Http::fake();
        Storage::fake('public');
    }

    protected function getPackageProviders($app)
    {
        // The order in which Laravel's package discovery loads them.
        return [
            BassetServiceProvider::class,
            BackpackServiceProvider::class,
            ThemeServiceProvider::class,
            GravatarServiceProvider::class,
            FortifyServiceProvider::class,
            AlertsServiceProvider::class,
            Backpack2FAServiceProvider::class,
        ];
    }

    protected function getPackageAliases($app)
    {
        return [
            'Alert' => \Prologue\Alerts\Facades\Alert::class,
            'Basset' => \Backpack\Basset\Facades\Basset::class,
            'CRUD' => \Backpack\CRUD\app\Library\CrudPanel\CrudPanelFacade::class,
            'Widget' => \Backpack\CRUD\app\Library\Widget::class,
        ];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('a', 32)),
            'database.default' => 'testing',
            'cache.default' => 'array',
            'session.driver' => 'array',
            'hashing.bcrypt.rounds' => 4,
            'auth.providers.users.model' => User::class,
            'backpack-2fa.user_model' => User::class,
            'backpack.base.user_model_fqn' => User::class,
            'backpack.base.middleware_class' => [CheckIfAdmin::class],
            'backpack.ui.view_namespace' => 'backpack.theme-tabler::',
            'backpack.ui.view_namespace_fallback' => 'backpack.theme-tabler::',
        ]);
    }

    protected function defineDatabaseMigrations()
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    /**
     * Guards keep their user in memory between requests of one test. Forget
     * them, so that each request sees only what the session holds.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
