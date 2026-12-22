<?php

namespace Renderbit\Backpack2fa\Tests;

use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

class TwoFactorTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    private const RECOVERY_CODE = 'recovery-code-1';

    private function user(): User
    {
        static $number = 0;

        return User::create([
            'name' => 'Admin',
            'email' => 'admin'.++$number.'@example.com',
            'password' => bcrypt('password'),
        ])->fresh();
    }

    private function userWithTwoFactor(bool $confirmed = false): User
    {
        $user = $this->user();
        $user->forceFill([
            'two_factor_secret' => encrypt(self::SECRET),
            'two_factor_recovery_codes' => encrypt(json_encode([self::RECOVERY_CODE])),
            'two_factor_confirmed_at' => $confirmed ? now() : null,
        ])->save();

        return $user->fresh();
    }

    /** Puts the user in the session as if only their password was checked. */
    private function startUnverifiedSession(User $user): void
    {
        $this->app['auth']->forgetGuards();
        backpack_auth()->login($user);
    }

    /** Uses Backpack's own login, which knows nothing about 2FA. */
    private function logIn(User $user): TestResponse
    {
        return $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
    }

    private function currentCode(User $user): string
    {
        return app(Google2FA::class)->getCurrentOtp(decrypt($user->fresh()->two_factor_secret));
    }

    private function assertTwoFactorUnchanged(User $user): void
    {
        $fresh = $user->fresh();
        $this->assertSame($user->two_factor_secret, $fresh->two_factor_secret);
        $this->assertSame($user->two_factor_recovery_codes, $fresh->two_factor_recovery_codes);
    }

    public static function confirmationStates(): array
    {
        return ['confirmed_at is null' => [false], 'confirmed_at is set' => [true]];
    }

    #[DataProvider('confirmationStates')]
    public function test_a_password_alone_cannot_disable_two_factor_through_fortify(bool $confirmed)
    {
        $user = $this->userWithTwoFactor($confirmed);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/user/confirm-password', ['password' => 'password']);
        $this->delete('/user/two-factor-authentication');

        $this->assertTwoFactorUnchanged($user);
        $this->app['auth']->forgetGuards();
        $this->assertGuest('backpack');
    }

    public static function fortifyRoutes(): array
    {
        return [
            'login' => ['POST', '/login'],
            'confirm password' => ['POST', '/user/confirm-password'],
            'enable 2FA' => ['POST', '/user/two-factor-authentication'],
            'confirm 2FA' => ['POST', '/user/confirmed-two-factor-authentication'],
            'disable 2FA' => ['DELETE', '/user/two-factor-authentication'],
            'QR code' => ['GET', '/user/two-factor-qr-code'],
            'secret key' => ['GET', '/user/two-factor-secret-key'],
            'read recovery codes' => ['GET', '/user/two-factor-recovery-codes'],
            'replace recovery codes' => ['POST', '/user/two-factor-recovery-codes'],
            'update password' => ['PUT', '/user/password'],
            'update profile' => ['PUT', '/user/profile-information'],
        ];
    }

    #[DataProvider('fortifyRoutes')]
    public function test_fortify_routes_are_not_available(string $method, string $uri)
    {
        $this->startUnverifiedSession($this->userWithTwoFactor());

        $this->withSession(['auth.password_confirmed_at' => time()])
            ->json($method, $uri)
            ->assertNotFound();
    }

    public function test_the_fortify_login_callback_checks_the_password_without_logging_in()
    {
        $user = $this->userWithTwoFactor();
        $attempt = fn (string $email, string $password) => (Fortify::$authenticateUsingCallback)(
            Request::create('/', 'POST', compact('email', 'password'))
        );

        $this->assertTrue($user->is($attempt($user->email, 'password')));
        $this->assertGuest('backpack');
        $this->assertNull($attempt($user->email, 'wrong'));
        $this->assertNull($attempt('nobody@example.com', 'password'));
    }

    public static function adminRoutes(): array
    {
        return [
            'dashboard' => ['GET', '/admin/dashboard'],
            'account form' => ['GET', '/admin/edit-account-info'],
            'update account' => ['POST', '/admin/edit-account-info'],
            'change password' => ['POST', '/admin/change-password'],
            '2FA settings' => ['GET', '/admin/two-factor'],
            'set up 2FA' => ['GET', '/admin/setup-two-factor'],
            'enable 2FA' => ['POST', '/admin/two-factor/enable'],
            'disable 2FA' => ['POST', '/admin/two-factor/disable'],
            'replace recovery codes' => ['POST', '/admin/two-factor/recovery-codes'],
            'download recovery codes' => ['POST', '/admin/two-factor/recovery-codes-download'],
        ];
    }

    #[DataProvider('adminRoutes')]
    public function test_an_unverified_session_is_sent_to_the_challenge(string $method, string $uri)
    {
        $user = $this->userWithTwoFactor();
        $this->startUnverifiedSession($user);

        $this->call($method, $uri)->assertRedirect(route('two-factor.login'));

        $this->assertTwoFactorUnchanged($user);
        // The challenge must open, and not send the user round in circles.
        $this->get(route('two-factor.login'))->assertOk();
    }

    public function test_a_user_without_two_factor_can_use_the_admin_pages()
    {
        $this->logIn($this->user());

        $this->get('/admin/dashboard')->assertOk();
    }

    public static function challengeUris(): array
    {
        return [['/two-factor-challenge'], ['/admin/two-factor-challenge']];
    }

    #[DataProvider('challengeUris')]
    public function test_login_with_a_code_works(string $uri)
    {
        $user = $this->userWithTwoFactor();
        $this->logIn($user);
        $this->get('/admin/dashboard')->assertRedirect(route('two-factor.login'));

        $this->post($uri, ['code' => $this->currentCode($user)])->assertRedirect(backpack_url('dashboard'));

        $this->get('/admin/dashboard')->assertOk();
        $this->get('/admin/two-factor')->assertOk();
    }

    public function test_login_with_a_recovery_code_works()
    {
        $this->logIn($this->userWithTwoFactor());
        $this->get('/admin/dashboard');

        $this->post('/two-factor-challenge', ['recovery_code' => self::RECOVERY_CODE]);

        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_a_wrong_code_does_not_log_in()
    {
        $this->logIn($this->userWithTwoFactor());
        $this->get('/admin/dashboard');

        $this->post('/two-factor-challenge', ['code' => 'wrong']);

        $this->get('/admin/dashboard')->assertRedirect(backpack_url('login'));
    }

    #[DataProvider('challengeUris')]
    public function test_code_attempts_are_limited_per_user(string $uri)
    {
        $this->logIn($this->userWithTwoFactor());
        $this->get('/admin/dashboard');

        foreach (range(1, 5) as $attempt) {
            $this->post($uri, ['code' => 'wrong'])->assertRedirect();
        }
        $this->post($uri, ['code' => 'wrong'])->assertTooManyRequests();

        // Another user on the same network is not affected.
        $this->logIn($this->userWithTwoFactor());
        $this->get('/admin/dashboard');
        $this->post($uri, ['code' => 'wrong'])->assertRedirect();
    }

    public function test_the_challenge_without_a_pending_login_goes_to_the_admin_login()
    {
        $this->get(route('two-factor.login'))->assertRedirect(backpack_url('login'));
    }

    public function test_a_remembered_login_stays_remembered_after_the_challenge()
    {
        $user = $this->userWithTwoFactor();
        $user->forceFill(['remember_token' => 'token'])->save();
        $cookie = backpack_auth()->getRecallerName();
        $this->withCookie($cookie, "{$user->id}|token|{$user->password}");

        $this->get('/admin/dashboard')
            ->assertRedirect(route('two-factor.login'))
            ->assertCookieExpired($cookie);
        $this->defaultCookies = []; // A browser drops the expired cookie.

        $this->post('/two-factor-challenge', ['code' => $this->currentCode($user)])->assertCookie($cookie);
    }

    public function test_a_verified_user_can_disable_two_factor()
    {
        $user = $this->userWithTwoFactor();
        $this->logIn($user);
        $this->get('/admin/dashboard');
        $this->post('/two-factor-challenge', ['code' => $this->currentCode($user)]);

        $this->post('/admin/two-factor/disable');

        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_a_guest_cannot_cancel_another_users_two_factor()
    {
        $user = $this->userWithTwoFactor();

        $this->get("/two-factor/cancel?param={$user->id}")->assertRedirect();

        $this->assertTwoFactorUnchanged($user);
    }

    public function test_a_password_alone_cannot_cancel_two_factor()
    {
        $user = $this->userWithTwoFactor();
        $this->logIn($user);
        $this->get("/two-factor/cancel?param={$user->id}");
        $this->get('/admin/dashboard');
        $this->get("/two-factor/cancel?param={$user->id}");

        $this->assertTwoFactorUnchanged($user);
    }

    public function test_a_pending_setup_can_be_cancelled_for_its_own_user_only()
    {
        $user = $this->user();
        $other = $this->userWithTwoFactor();
        $this->logIn($user);
        $this->get(route('two-factor.setup'))->assertRedirect(route('two-factor.login'));
        $this->get(route('two-factor.login'))->assertOk()->assertSee('Two-Factor Setup');

        $this->get("/two-factor/cancel?param={$other->id}")->assertRedirect();

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_recovery_codes);
        $this->assertTwoFactorUnchanged($other);
    }

    public function test_a_finished_setup_cannot_be_cancelled()
    {
        $user = $this->user();
        $this->logIn($user);
        $this->get(route('two-factor.setup'));
        $this->post('/two-factor-challenge', ['code' => $this->currentCode($user)]);

        $this->get("/two-factor/cancel?param={$user->id}");

        $this->assertNotNull($user->fresh()->two_factor_secret);
    }

    public function test_a_stale_setup_cannot_cancel_a_later_one()
    {
        $user = $this->user();
        $this->logIn($user);
        $this->get(route('two-factor.setup'));
        $user->forceFill(['two_factor_secret' => encrypt('NEWSECRETNEWSECR')])->save();

        $this->get('/two-factor/cancel');

        $this->assertNotNull($user->fresh()->two_factor_secret);
    }

    public function test_enabling_from_the_settings_page_can_be_cancelled()
    {
        $user = $this->user();
        $this->logIn($user);
        $this->post('/admin/two-factor/enable')->assertOk();
        $this->assertNotNull($user->fresh()->two_factor_secret);

        $this->get('/two-factor/cancel')->assertRedirect(route('admin.twofactor.index'));

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->get('/admin/two-factor')->assertOk();
    }

    public function test_enabling_from_the_settings_page_asks_for_a_code()
    {
        $user = $this->user();
        $this->logIn($user);
        $this->post('/admin/two-factor/enable')->assertOk();

        $this->get('/admin/two-factor')->assertRedirect(route('two-factor.login'));
        $this->post('/two-factor-challenge', ['code' => $this->currentCode($user)]);

        $this->get('/admin/two-factor')->assertOk();
    }
}
