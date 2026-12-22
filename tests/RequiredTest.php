<?php

namespace Renderbit\Backpack2fa\Tests;

use Illuminate\Contracts\Container\BindingResolutionException;
use Laravel\Fortify\Fortify;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Renderbit\Backpack2fa\Tests\Fixtures\RequireForBoss;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

class RequiredTest extends TestCase
{
    private const NOTICE = 'Your account must use 2FA.';

    private function logIn(string $email = 'admin@example.com', ?string $secret = null): User
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => $email,
            'password' => bcrypt('password'),
            'two_factor_secret' => $secret ? encrypt($secret) : null,
        ]);
        $this->post('/admin/login', ['email' => $email, 'password' => 'password']);

        return $user;
    }

    private function finishSetup(): void
    {
        $this->post(route('two-factor.setup.store'))->assertRedirect(route('two-factor.setup'));
        $secret = Fortify::currentEncrypter()->decrypt(session('auth.two_factor_pending_setup')['secret']);
        $this->post(route('two-factor.setup.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)])
            ->assertRedirect(route('admin.twofactor.index'));
    }

    public function test_two_factor_is_optional_by_default()
    {
        $this->assertFalse(config('backpack-2fa.required'));
        $this->logIn();

        $this->get('/admin/dashboard')->assertOk();
        $this->get(route('two-factor.setup'))->assertOk()->assertDontSee(self::NOTICE);
    }

    public static function blockedRoutes(): array
    {
        return [
            'dashboard' => ['GET', '/admin/dashboard'],
            'account form' => ['GET', '/admin/edit-account-info'],
            'change password' => ['POST', '/admin/change-password'],
            'replace recovery codes' => ['POST', '/admin/two-factor/recovery-codes'],
        ];
    }

    #[DataProvider('blockedRoutes')]
    public function test_a_required_user_without_two_factor_is_sent_to_setup(string $method, string $uri)
    {
        config(['backpack-2fa.required' => true]);
        $this->logIn();

        $this->call($method, $uri)->assertRedirect(route('two-factor.setup'));

        $this->get(route('two-factor.setup'))->assertOk()->assertSee(self::NOTICE);
    }

    public function test_an_ajax_request_gets_an_error_with_the_setup_url()
    {
        config(['backpack-2fa.required' => true]);
        $this->logIn();

        $this->getJson('/admin/dashboard')
            ->assertForbidden()
            ->assertJson(['setup_url' => route('two-factor.setup')]);
    }

    public function test_a_required_user_can_finish_setup_and_go_on()
    {
        config(['backpack-2fa.required' => true]);
        $this->logIn();
        $this->post(route('two-factor.setup.store'));
        $this->get(route('two-factor.setup'))->assertOk()->assertSee('Turn on 2FA')->assertSee(self::NOTICE);

        $this->finishSetup();

        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_a_required_user_can_start_setup_from_the_settings_page()
    {
        config(['backpack-2fa.required' => true]);
        $this->logIn();

        $this->get(route('admin.twofactor.index'))->assertOk()->assertSee('Enable 2FA');
        $this->post(route('admin.twofactor.enable'))->assertRedirect(route('two-factor.setup'));

        $this->get(route('two-factor.setup'))->assertOk()->assertSee('Turn on 2FA');
    }

    public function test_cancelling_does_not_loop_or_open_the_admin_pages()
    {
        config(['backpack-2fa.required' => true]);
        $this->logIn();
        $this->post(route('two-factor.setup.store'));

        $this->followingRedirects()->post(route('twofactor.cancel'))
            ->assertOk()
            ->assertSee('2FA setup cancelled.');

        $this->get('/admin/dashboard')->assertRedirect(route('two-factor.setup'));
        $this->get(route('two-factor.setup'))->assertOk()->assertSee('Start setup');
    }

    public function test_a_required_user_can_log_out()
    {
        config(['backpack-2fa.required' => true]);
        $this->logIn();

        $this->post('/admin/logout')->assertRedirect();

        $this->app['auth']->forgetGuards();
        $this->assertGuest('backpack');
    }

    public function test_a_required_user_can_log_out_through_a_route_behind_the_middleware()
    {
        config(['backpack-2fa.required' => true]);
        $this->app['router']->post('/own-logout', fn () => 'bye')
            ->middleware(['web', 'admin'])->name('backpack.auth.logout');
        $this->logIn();

        $this->post('/own-logout')->assertOk()->assertSee('bye');
    }

    public function test_a_required_user_who_turns_two_factor_off_must_set_it_up_again()
    {
        config(['backpack-2fa.required' => true]);
        $user = $this->logIn();
        $this->finishSetup();

        $this->followingRedirects()->from(route('admin.twofactor.index'))->post(route('admin.twofactor.disable'), ['current_password' => 'password'])
            ->assertOk()
            ->assertSee('2FA disabled successfully.')
            ->assertSee('Enable 2FA');

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->get('/admin/dashboard')->assertRedirect(route('two-factor.setup'));
        $this->finishSetup();
        $this->get('/admin/dashboard')->assertOk();
    }

    public static function requiredSettings(): array
    {
        return ['for all' => [true], 'for some' => [RequireForBoss::class]];
    }

    #[DataProvider('requiredSettings')]
    public function test_a_password_alone_still_leads_to_the_challenge(bool|string $required)
    {
        config(['backpack-2fa.required' => $required]);
        $user = $this->logIn('boss@example.com', 'JBSWY3DPEHPK3PXP');

        foreach (['/admin/dashboard', '/admin/setup-two-factor', '/admin/two-factor'] as $uri) {
            $this->app['auth']->forgetGuards();
            backpack_auth()->login($user);
            $this->get($uri)->assertRedirect(route('two-factor.login'));
        }
    }

    public function test_a_class_can_require_it_for_some_users_only()
    {
        config(['backpack-2fa.required' => RequireForBoss::class]);

        $this->logIn();
        $this->get('/admin/dashboard')->assertOk();
        $this->get(route('two-factor.setup'))->assertDontSee(self::NOTICE);
        $this->post('/admin/logout');

        $this->logIn('boss@example.com');
        $this->get('/admin/dashboard')->assertRedirect(route('two-factor.setup'));
        $this->get(route('two-factor.setup'))->assertSee(self::NOTICE);
    }

    public static function envValues(): array
    {
        // Laravel's env() turns "true" and "false" into booleans, but not these.
        return ['1' => ['1', true], 'on' => ['on', true], '0' => ['0', false], 'empty' => ['', false], 'null' => [null, false]];
    }

    #[DataProvider('envValues')]
    public function test_the_setting_accepts_values_from_the_environment(?string $value, bool $required)
    {
        config(['backpack-2fa.required' => $value]);
        $this->logIn();

        $response = $this->get('/admin/dashboard');

        $required ? $response->assertRedirect(route('two-factor.setup')) : $response->assertOk();
    }

    public function test_a_misspelled_class_does_not_turn_the_requirement_off()
    {
        config(['backpack-2fa.required' => 'App\\Missing']);
        $this->logIn();
        $this->withoutExceptionHandling();

        $this->expectException(BindingResolutionException::class);
        $this->get('/admin/dashboard');
    }
}
