<?php

namespace Renderbit\Backpack2fa\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Fortify;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Renderbit\Backpack2fa\Tests\Fixtures\Admin;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

class SettingsTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    private const DISABLE = '/admin/two-factor/disable';

    private const REPLACE = '/admin/two-factor/recovery-codes';

    private const DOWNLOAD = '/admin/two-factor/recovery-codes-download';

    private const LOCKED = 'Too many attempts. Please try again in 15 minutes.';

    protected function tearDown(): void
    {
        // Older versions of Fortify do not have this setting.
        if (property_exists(Fortify::class, 'recoveryCodeGenerator')) {
            Fortify::$recoveryCodeGenerator = null;
        }

        parent::tearDown();
    }

    private function createUser(array $attributes = [], string $model = User::class): User
    {
        static $number = 0;

        return $model::create($attributes + [
            'name' => 'Admin',
            'email' => 'settings'.++$number.'@example.com',
            'password' => bcrypt('password'),
        ])->fresh();
    }

    private function createUserWithTwoFactor(array $attributes = [], string $model = User::class): User
    {
        return $this->createUser($attributes + [
            'two_factor_secret' => encrypt(self::SECRET),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ], $model);
    }

    /**
     * Logs in with the password and, for a user with 2FA, a code. Fortify
     * accepts each code once, so a second login must use the next one.
     */
    private function logIn(User $user, string $password = 'password', int $nextCode = 0): void
    {
        $this->post('/admin/login', ['email' => $user->email, 'password' => $password]);

        if ($user->two_factor_secret) {
            $this->get('/admin/two-factor')->assertRedirect(route('two-factor.login'));
            $google2fa = app(Google2FA::class);
            $this->post('/two-factor-challenge', [
                'code' => $google2fa->oathTotp(decrypt($user->two_factor_secret), $google2fa->getTimestamp() + $nextCode),
            ]);
        }

        $this->get('/admin/two-factor')->assertOk();
    }

    private function assertTwoFactorUnchanged(User $user): void
    {
        foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'] as $column) {
            $this->assertEquals($user->$column, $user->fresh()->$column, $column);
        }
    }

    private function assertRefused(TestResponse $response, string $message): void
    {
        $response->assertRedirect(route('admin.twofactor.index'))
            ->assertSessionHasErrors(['current_password' => $message]);
    }

    private function settingsPage(): \DOMXPath
    {
        $document = new \DOMDocument();
        @$document->loadHTML($this->get('/admin/two-factor')->assertOk()->getContent());

        return new \DOMXPath($document);
    }

    public static function protectedRoutes(): array
    {
        return ['disable' => [self::DISABLE], 'replace' => [self::REPLACE], 'download' => [self::DOWNLOAD]];
    }

    // Issue #13

    public function test_finishing_the_setup_fires_the_events_of_fortify()
    {
        Event::fake([TwoFactorAuthenticationEnabled::class, TwoFactorAuthenticationConfirmed::class]);
        $user = $this->createUser();
        $this->logIn($user);

        $this->post(route('two-factor.setup'));
        $this->post(route('two-factor.setup.confirm'), ['code' => 'wrong']);
        Event::assertNothingDispatched();

        $secret = Fortify::currentEncrypter()->decrypt(session('auth.two_factor_pending_setup')['secret']);
        $this->post(route('two-factor.setup.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)]);

        foreach ([TwoFactorAuthenticationEnabled::class, TwoFactorAuthenticationConfirmed::class] as $event) {
            Event::assertDispatchedTimes($event, 1);
            Event::assertDispatched($event, fn ($event) => $event->user->is($user) && $event->user->two_factor_confirmed_at);
        }
    }

    public function test_disabling_clears_all_columns_and_fires_the_event_of_fortify()
    {
        Event::fake([TwoFactorAuthenticationDisabled::class]);
        $user = $this->createUserWithTwoFactor();
        $this->logIn($user);

        $this->post(self::DISABLE, ['current_password' => 'password'])
            ->assertRedirect()
            ->assertSessionHas('status', '2FA disabled successfully.');

        $fresh = $user->fresh();
        $this->assertNull($fresh->two_factor_secret);
        $this->assertNull($fresh->two_factor_recovery_codes);
        $this->assertNull($fresh->two_factor_confirmed_at);
        Event::assertDispatched(TwoFactorAuthenticationDisabled::class, fn ($event) => $event->user->is($user));
    }

    public function test_replacing_the_codes_fires_the_event_of_fortify()
    {
        Event::fake([RecoveryCodesGenerated::class]);
        $user = $this->createUserWithTwoFactor();
        $this->logIn($user);

        $this->post(self::REPLACE, ['current_password' => 'password']);

        Event::assertDispatched(RecoveryCodesGenerated::class, fn ($event) => $event->user->is($user));
    }

    public function test_the_recovery_code_generator_of_the_app_is_used()
    {
        if (!method_exists(Fortify::class, 'generateRecoveryCodesUsing')) {
            $this->markTestSkipped('This version of Fortify has no setting for the generator.');
        }

        Fortify::generateRecoveryCodesUsing(fn () => 'my-own-code');
        $user = $this->createUser();
        $this->logIn($user);
        $this->post(route('two-factor.setup'));
        $secret = Fortify::currentEncrypter()->decrypt(session('auth.two_factor_pending_setup')['secret']);
        $this->post(route('two-factor.setup.confirm'), ['code' => app(Google2FA::class)->getCurrentOtp($secret)]);
        $this->assertSame(array_fill(0, 8, 'my-own-code'), $user->fresh()->recoveryCodes());

        Fortify::generateRecoveryCodesUsing(fn () => 'another-code');
        $this->post(self::REPLACE, ['current_password' => 'password']);
        $this->assertSame(array_fill(0, 8, 'another-code'), $user->fresh()->recoveryCodes());
    }

    #[DataProvider('protectedRoutes')]
    public function test_nothing_happens_for_a_user_without_two_factor(string $uri)
    {
        $user = $this->createUser();
        $this->logIn($user);

        $this->post($uri, ['current_password' => 'password'])
            ->assertRedirect(route('admin.twofactor.index'))
            ->assertSessionHas('error', '2FA is not enabled.');

        $this->assertTwoFactorUnchanged($user);
    }

    // Issue #17

    public function test_the_settings_page_shows_error_messages()
    {
        $this->logIn($this->createUser());

        $this->followingRedirects()->post(self::DOWNLOAD)->assertOk()->assertSee('2FA is not enabled.');
    }

    // Issue #19

    public static function wrongPasswords(): array
    {
        $cases = [];
        foreach (self::protectedRoutes() as $name => [$uri]) {
            $cases["$name, none"] = [$uri, []];
            $cases["$name, empty"] = [$uri, ['current_password' => '']];
            $cases["$name, wrong"] = [$uri, ['current_password' => 'wrong']];
            $cases["$name, array"] = [$uri, ['current_password' => ['password']]];
        }

        return $cases;
    }

    #[DataProvider('wrongPasswords')]
    public function test_the_current_password_is_needed(string $uri, array $input)
    {
        $user = $this->createUserWithTwoFactor();
        $this->logIn($user);

        // Fortify's own mark of a recent password check must not count.
        $response = $this->withSession(['auth.password_confirmed_at' => time()])->post($uri, $input);

        $this->assertRefused($response, 'The password is incorrect.');
        $this->assertTwoFactorUnchanged($user);
        $this->get('/admin/two-factor')->assertSee('The password is incorrect.');
    }

    public function test_a_correct_password_is_not_remembered()
    {
        $user = $this->createUserWithTwoFactor();
        $this->logIn($user);
        $this->post(self::DOWNLOAD, ['current_password' => 'password'])->assertOk();

        $this->post(self::DISABLE)->assertSessionHasErrors('current_password');

        $this->assertTwoFactorUnchanged($user);
    }

    public function test_the_password_is_checked_against_the_user_of_the_guard_of_backpack()
    {
        config([
            'backpack.base.guard' => 'admins',
            'fortify.guard' => 'admins',
            'auth.guards.admins' => ['driver' => 'session', 'provider' => 'admins'],
            'auth.providers.admins' => ['driver' => 'eloquent', 'model' => Admin::class],
        ]);
        Schema::create('admins', function (Blueprint $table) {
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
        // Both have ID 1, each in their own table.
        $this->createUserWithTwoFactor(['password' => bcrypt('user-password')]);
        $admin = $this->createUserWithTwoFactor(['password' => bcrypt('admin-password')], Admin::class);
        $this->logIn($admin, 'admin-password');

        $this->assertRefused(
            $this->post(self::DISABLE, ['current_password' => 'user-password']),
            'The password is incorrect.'
        );
        $this->assertTwoFactorUnchanged($admin);

        $this->post(self::DISABLE, ['current_password' => 'admin-password']);
        $this->assertNull($admin->fresh()->two_factor_secret);
    }

    #[DataProvider('protectedRoutes')]
    public function test_wrong_passwords_on_any_route_lock_all_three(string $uri)
    {
        $user = $this->createUserWithTwoFactor();
        $this->logIn($user);

        foreach ([self::DISABLE, self::REPLACE, self::DOWNLOAD, self::DISABLE, self::REPLACE] as $wrongUri) {
            $this->assertRefused($this->post($wrongUri, ['current_password' => 'wrong']), 'The password is incorrect.');
        }

        $this->assertRefused($this->post($uri, ['current_password' => 'password']), self::LOCKED);
        $this->assertTwoFactorUnchanged($user);

        // A new session and IP address do not help.
        $this->post('/admin/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->logIn($user, nextCode: 1);
        $this->assertRefused($this->post($uri, ['current_password' => 'password']), self::LOCKED);
        $this->assertTwoFactorUnchanged($user);
    }

    public function test_the_lock_ends_and_does_not_affect_other_users()
    {
        $user = $this->createUserWithTwoFactor();
        $this->logIn($user);
        for ($i = 0; $i < 6; $i++) {
            $this->post(self::DISABLE, ['current_password' => 'wrong']);
        }
        $this->post('/admin/logout');

        $other = $this->createUserWithTwoFactor(['two_factor_secret' => encrypt('NEWSECRETNEWSECR')]);
        $this->logIn($other);
        $this->post(self::DISABLE, ['current_password' => 'password']);
        $this->assertNull($other->fresh()->two_factor_secret);
        $this->post('/admin/logout');

        $this->travel(15 * 60 + 1)->seconds();
        $this->logIn($user, nextCode: 1);
        $this->post(self::DISABLE, ['current_password' => 'password']);
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_a_correct_password_clears_earlier_wrong_ones()
    {
        $this->logIn($this->createUserWithTwoFactor());

        for ($round = 0; $round < 2; $round++) {
            for ($i = 0; $i < 4; $i++) {
                $this->post(self::DOWNLOAD, ['current_password' => 'wrong']);
            }
            $this->post(self::DOWNLOAD, ['current_password' => 'password'])->assertOk();
        }
    }

    public function test_the_page_asks_for_the_password_and_for_confirmation()
    {
        $this->logIn($this->createUserWithTwoFactor());

        $page = $this->settingsPage();

        $form = '//form[@method="POST" and .//input[@name="_token"]'
            .' and .//input[@name="current_password" and @type="password" and @required]]';
        foreach ([self::DISABLE => true, self::REPLACE => true, self::DOWNLOAD => false] as $uri => $confirm) {
            $button = $page->query($form.'//button[@formaction="'.url($uri).'"]');
            $this->assertCount(1, $button, $uri);
            $this->assertSame($confirm, $button->item(0)->hasAttribute('data-confirm'), $uri);
        }
    }
}
