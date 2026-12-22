<?php

namespace Renderbit\Backpack2fa\Tests;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Renderbit\Backpack2fa\Backpack2FAServiceProvider;

class PackageTest extends TestCase
{
    /** Runs before the providers register, like an app's own config files. */
    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        // Not the defaults, so that a change by the package would show.
        $app['config']->set([
            'fortify.guard' => 'web',
            'fortify.home' => '/app-home',
            'fortify.features' => ['two-factor-authentication'],
            'fortify-options.two-factor-authentication' => ['confirm' => true, 'window' => 3],
        ]);
    }

    public function test_the_apps_fortify_settings_stay_except_the_guard()
    {
        $this->assertSame('backpack', config('fortify.guard'));
        $this->assertSame('/app-home', config('fortify.home'));
        $this->assertSame(['two-factor-authentication'], config('fortify.features'));
        $this->assertSame(
            ['confirm' => true, 'window' => 3],
            config('fortify-options.two-factor-authentication')
        );
    }

    public function test_the_package_publishes_only_its_own_config()
    {
        $files = ServiceProvider::pathsToPublish(Backpack2FAServiceProvider::class, 'config');

        $this->assertSame([config_path('backpack-2fa.php')], array_values($files));
    }

    public function test_booting_writes_nothing_to_the_log()
    {
        $log = Log::spy();

        (new Backpack2FAServiceProvider($this->app))->boot();

        $log->shouldNotHaveReceived('info');
    }

    public function test_composer_lists_the_packages_that_the_code_uses()
    {
        $require = json_decode(file_get_contents(__DIR__.'/../composer.json'), true)['require'];

        foreach (['laravel/fortify', 'pragmarx/google2fa', 'bacon/bacon-qr-code'] as $package) {
            $this->assertArrayHasKey($package, $require);
        }
    }
}
