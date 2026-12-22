<?php

namespace Renderbit\Backpack2fa\Tests;

use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

class LoginFlowTest extends TestCase
{
    private const RECOVERY_CODE = 'recovery-code-1';

    private const JSON = ['Accept' => 'application/json'];

    // What jQuery sends when no data type is set.
    private const AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'];

    /** Queued cookies stay in memory between requests of one test. Drop them. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        Cookie::flushQueuedCookies();

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }

    private function user(bool $twoFactor = true): User
    {
        static $number = 0;

        $user = User::create([
            'name' => 'Admin',
            'email' => 'login'.++$number.'@example.com',
            'password' => bcrypt('password'),
        ]);

        if ($twoFactor) {
            $user->forceFill([
                'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                'two_factor_recovery_codes' => encrypt(json_encode([self::RECOVERY_CODE])),
            ])->save();
        }

        return $user->fresh();
    }

    private function logIn(User $user, bool $remember = false): TestResponse
    {
        return $this->post('/admin/login', array_filter([
            'email' => $user->email,
            'password' => 'password',
            'remember' => $remember ? 'on' : null,
        ]));
    }

    private function submitCode(array $headers = []): TestResponse
    {
        return $this->post('/admin/two-factor-challenge', ['recovery_code' => self::RECOVERY_CODE], $headers);
    }

    private function cookie(): string
    {
        return backpack_auth()->getRecallerName();
    }

    public static function jsonHeaders(): array
    {
        return ['JSON' => [self::JSON], 'AJAX' => [self::AJAX]];
    }

    // #7

    public function test_ticking_remember_me_sets_the_cookie_once_the_code_is_accepted()
    {
        $this->logIn($this->user(), remember: true)->assertCookie($this->cookie());
        $this->get('/admin/dashboard')->assertRedirect(route('two-factor.login'));
        $this->post('/admin/two-factor-challenge', ['code' => 'wrong'])->assertCookieMissing($this->cookie());

        $this->submitCode()->assertCookie($this->cookie());
    }

    public function test_a_login_without_remember_me_sets_no_cookie()
    {
        // The first user leaves at the challenge. Their choice must not carry over.
        $this->logIn($this->user(), remember: true);
        $this->get('/admin/dashboard');

        $this->logIn($this->user());
        $this->get('/admin/dashboard');

        $this->submitCode()->assertCookieMissing($this->cookie());
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_another_users_choice_does_not_change_a_pending_login()
    {
        $this->logIn($this->user());
        $this->get('/admin/dashboard');

        // This login leaves the pending one in the session.
        $this->logIn($this->user(twoFactor: false), remember: true);

        $this->submitCode()->assertCookieMissing($this->cookie());
    }

    public function test_a_login_on_another_guard_does_not_change_the_choice()
    {
        $user = $this->user();
        $this->logIn($user);
        event(new Login('other', $user, true));
        $this->get('/admin/dashboard');

        $this->submitCode()->assertCookieMissing($this->cookie());
    }

    // #8

    public function test_an_accepted_code_leads_to_the_page_the_user_asked_for()
    {
        $page = url('/admin/edit-account-info?tab=password');
        $this->get($page)->assertRedirect(backpack_url('login'));
        $this->logIn($this->user())->assertRedirect($page);
        $this->get($page)->assertRedirect(route('two-factor.login'));

        $this->submitCode()->assertRedirect($page);

        $this->get($page)->assertOk();
    }

    public function test_a_guest_stopped_by_this_middleware_gets_back_to_the_page()
    {
        $this->defineTwoFactorRoute();

        $this->get('/reports')->assertRedirect(backpack_url('login'));

        $this->logIn($this->user())->assertRedirect(url('/reports'));
    }

    // #12

    /** A route that relies on the "twofactor" middleware alone. */
    private function defineTwoFactorRoute(): void
    {
        Route::get('/reports', fn () => 'secret')->middleware(['web', 'twofactor']);
    }

    #[DataProvider('jsonHeaders')]
    public function test_a_guest_gets_a_401(array $headers)
    {
        $this->defineTwoFactorRoute();

        $this->get('/reports', $headers)
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated.']);
    }

    #[DataProvider('jsonHeaders')]
    public function test_a_session_without_a_code_gets_a_423_with_the_challenge_url(array $headers)
    {
        $this->logIn($this->user());

        $this->get('/admin/dashboard', $headers)
            ->assertStatus(423)
            ->assertExactJson([
                'message' => 'Two factor authentication required.',
                'challenge_url' => route('two-factor.login'),
            ]);

        // The session is still locked out, and the challenge opens.
        $this->app['auth']->forgetGuards();
        $this->assertGuest('backpack');
        $this->get(route('two-factor.login'))->assertOk();
    }

    public function test_a_json_request_does_not_replace_the_page_the_user_asked_for()
    {
        $page = url('/admin/edit-account-info');
        $this->get($page);
        $this->post('/admin/login', ['email' => $this->user()->email, 'password' => 'password'], self::JSON)
            ->assertNoContent();
        $this->get('/admin/dashboard', self::JSON)->assertStatus(423);

        $this->submitCode()->assertRedirect($page);
    }

    #[DataProvider('jsonHeaders')]
    public function test_an_accepted_code_gets_a_204(array $headers)
    {
        $this->logIn($this->user());
        $this->get('/admin/dashboard', $headers);

        $this->submitCode($headers)->assertNoContent();

        $this->get('/admin/dashboard')->assertOk();
    }

    #[DataProvider('jsonHeaders')]
    public function test_a_wrong_code_gets_a_422_until_the_lock_gives_a_429(array $headers)
    {
        $this->logIn($this->user());
        $this->get('/admin/dashboard', $headers);

        foreach (['code', 'recovery_code', 'code', 'recovery_code', 'code'] as $field) {
            $this->post('/admin/two-factor-challenge', [$field => 'wrong'], $headers)
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        $this->submitCode($headers)->assertTooManyRequests();
        $this->get('/admin/dashboard')->assertRedirect(backpack_url('login'));
    }

    public function test_a_wrong_code_on_the_page_still_goes_back_to_the_challenge()
    {
        $this->logIn($this->user());
        $this->get('/admin/dashboard');

        $this->post('/admin/two-factor-challenge', ['code' => 'wrong'])
            ->assertRedirect(route('two-factor.login'))
            ->assertSessionHasErrors('code');
    }
}
