<?php

namespace Renderbit\Backpack2fa\Tests;

use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Renderbit\Backpack2fa\Tests\Fixtures\CoreUiV2ServiceProvider;
use Renderbit\Backpack2fa\Tests\Fixtures\CoreUiV4ServiceProvider;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

class ThemeTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [...parent::getPackageProviders($app), CoreUiV2ServiceProvider::class, CoreUiV4ServiceProvider::class];
    }

    public static function themes(): array
    {
        return [
            'Tabler' => ['backpack.theme-tabler::'],
            'CoreUI v2' => ['backpack.theme-coreuiv2::'],
            'CoreUI v4' => ['backpack.theme-coreuiv4::'],
        ];
    }

    private function logIn(string $theme, ?string $secret, ?string $fallback = null): void
    {
        config([
            'backpack.ui.view_namespace' => $theme,
            'backpack.ui.view_namespace_fallback' => $fallback ?? $theme,
        ]);
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
            'two_factor_secret' => $secret ? encrypt($secret) : null,
        ]);
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
    }

    private function openChallenge(): TestResponse
    {
        $this->get('/admin/dashboard')->assertRedirect(route('two-factor.login'));

        return $this->get(route('two-factor.login'))->assertOk()->assertSee('Authenticator Code');
    }

    #[DataProvider('themes')]
    public function test_the_challenge_opens(string $theme)
    {
        $this->logIn($theme, 'JBSWY3DPEHPK3PXP');

        $this->openChallenge()->assertViewIs('backpack-2fa::auth.two-factor-challenge');
    }

    #[DataProvider('themes')]
    public function test_the_setup_and_settings_pages_open(string $theme)
    {
        $this->logIn($theme, null);

        $this->get('/admin/two-factor')->assertOk();
        $this->get(route('two-factor.setup'))->assertOk()->assertSee('Start setup');
        $this->post(route('two-factor.setup'));
        $this->get(route('two-factor.setup'))->assertOk()->assertSee('Turn on 2FA');
    }

    public function test_a_theme_without_layouts_uses_those_of_the_fallback_theme()
    {
        $used = [];
        View::composer('*', function ($view) use (&$used) {
            $used[] = $view->name();
        });
        $this->logIn('my-theme::', 'JBSWY3DPEHPK3PXP', 'backpack.theme-tabler::');
        View::addNamespace('my-theme', __DIR__.'/Fixtures');

        $this->openChallenge();

        $this->assertContains('backpack.theme-tabler::layouts.auth', $used);
    }
}
