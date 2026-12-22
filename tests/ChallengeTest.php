<?php

namespace Renderbit\Backpack2fa\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Renderbit\Backpack2fa\Http\Controllers\TwoFactorProfileController;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

class ChallengeTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXP';

    private const RECOVERY_CODE = 'recovery-code-1';

    private const BLANK_MESSAGE = 'Enter an authentication code or a recovery code.';

    private array $extraConfig = [];

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set($this->extraConfig);
    }

    /** Routes read the config while the app starts, so start it again. */
    private function restartWith(array $config): void
    {
        $this->tearDown();
        $this->extraConfig = $config;
        $this->setUp();
    }

    private function userWithTwoFactor(): User
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
        ]);
        $user->forceFill([
            'two_factor_secret' => encrypt(self::SECRET),
            'two_factor_recovery_codes' => encrypt(json_encode([self::RECOVERY_CODE])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user->fresh();
    }

    /** Checks only the password, then opens the challenge. */
    private function startChallenge(): User
    {
        $user = $this->userWithTwoFactor();
        backpack_auth()->login($user);
        $this->get(backpack_url('dashboard'))->assertRedirect(route('two-factor.login'));

        return $user;
    }

    private function currentCode(): string
    {
        return app(Google2FA::class)->getCurrentOtp(self::SECRET);
    }

    private function formAction(string $html): string
    {
        $document = new \DOMDocument();
        @$document->loadHTML($html);

        return (new \DOMXPath($document))->evaluate('string(//form[.//input[@name="code"]]/@action)');
    }

    private function assertNotLoggedIn(): void
    {
        $this->app['auth']->forgetGuards();
        $this->assertGuest('backpack');
    }

    public static function challengeUris(): array
    {
        return [
            'old path' => ['/two-factor-challenge'],
            'admin path' => ['/admin/two-factor-challenge'],
        ];
    }

    public static function challengeUrisAndFields(): array
    {
        return [
            'old path, code' => ['/two-factor-challenge', 'code'],
            'old path, recovery code' => ['/two-factor-challenge', 'recovery_code'],
            'admin path, code' => ['/admin/two-factor-challenge', 'code'],
            'admin path, recovery code' => ['/admin/two-factor-challenge', 'recovery_code'],
        ];
    }

    // #10

    #[DataProvider('challengeUrisAndFields')]
    public function test_a_code_sent_after_two_factor_was_turned_off_goes_to_the_login(string $uri, string $field)
    {
        // Leave the recovery codes in place: they must not log anyone in either.
        $this->startChallenge()->forceFill(['two_factor_secret' => null])->save();
        $codes = ['code' => $this->currentCode(), 'recovery_code' => self::RECOVERY_CODE];

        $this->post($uri, [$field => $codes[$field]])
            ->assertRedirect(backpack_url('login'))
            ->assertSessionMissing(['login.id', 'login.remember']);

        $this->assertNotLoggedIn();
    }

    public function test_the_challenge_page_goes_to_the_login_after_two_factor_was_turned_off()
    {
        $this->startChallenge()->forceFill(['two_factor_secret' => null])->save();

        $this->get(route('two-factor.login'))
            ->assertRedirect(backpack_url('login'))
            ->assertSessionMissing(['login.id', 'login.remember']);

        $this->assertNotLoggedIn();
    }

    public function test_the_download_is_empty_when_there_are_no_recovery_codes()
    {
        $user = $this->startChallenge();
        $this->post('/admin/two-factor-challenge', ['code' => $this->currentCode()]);
        $user->forceFill(['two_factor_recovery_codes' => null])->save();

        $response = $this->post(route('admin.twofactor.download'), ['current_password' => 'password'])
            ->assertOk()
            ->assertDownload('recovery-codes.txt');

        $this->assertSame('', $response->streamedContent());
    }

    #[DataProvider('challengeUris')]
    public function test_a_recovery_code_is_wrong_and_counts_when_there_are_no_recovery_codes(string $uri)
    {
        $this->startChallenge()->forceFill(['two_factor_recovery_codes' => null])->save();

        for ($i = 0; $i < 5; $i++) {
            $this->post($uri, ['recovery_code' => self::RECOVERY_CODE])
                ->assertRedirect(route('two-factor.login'))
                ->assertSessionHasErrors('recovery_code');
        }

        $this->post($uri, ['code' => $this->currentCode()])
            ->assertSessionHasErrors(['code' => 'Too many attempts. Please try again in 15 minutes.']);
        $this->assertNotLoggedIn();
    }

    public function test_a_code_works_next_to_a_recovery_code_when_there_are_no_recovery_codes()
    {
        $this->startChallenge()->forceFill(['two_factor_recovery_codes' => null])->save();

        $this->post('/admin/two-factor-challenge', ['code' => $this->currentCode(), 'recovery_code' => 'wrong'])
            ->assertRedirect(backpack_url('dashboard'));
    }

    // #11

    public function test_the_challenge_opens_without_backpacks_auth_routes()
    {
        $this->restartWith(['backpack.base.setup_auth_routes' => false]);
        $this->assertFalse(Route::has('backpack.auth.logout'));
        $this->startChallenge();

        $this->get(route('two-factor.login'))
            ->assertOk()
            ->assertSee('href="'.backpack_url('logout').'"', false);
    }

    public function test_the_settings_page_sends_guests_to_the_login_without_backpacks_auth_routes()
    {
        $this->restartWith(['backpack.base.setup_auth_routes' => false]);

        // The middleware stops guests first, so call the controller directly.
        $response = (new TwoFactorProfileController())->index(Request::create('/'));

        $this->assertSame(backpack_url('login'), $response->getTargetUrl());
    }

    // #16

    #[DataProvider('challengeUris')]
    public function test_blank_submissions_do_not_count_towards_the_lock(string $uri)
    {
        $this->startChallenge();

        foreach ([[], ['code' => '', 'recovery_code' => ''], ['code' => '  '], ['recovery_code' => '  '], [], []] as $input) {
            $this->post($uri, $input)
                ->assertRedirect(route('two-factor.login'))
                ->assertSessionHasErrors(['code' => self::BLANK_MESSAGE]);
        }
        $this->assertNotLoggedIn();

        $this->post($uri, ['code' => $this->currentCode()])->assertRedirect(backpack_url('dashboard'));
        $this->get('/admin/dashboard')->assertOk();
    }

    #[DataProvider('challengeUris')]
    public function test_blank_submissions_do_not_clear_the_count(string $uri)
    {
        $this->startChallenge();

        for ($i = 0; $i < 5; $i++) {
            $this->post($uri, ['code' => 'wrong']);
            $this->post($uri);
        }

        $this->post($uri, ['code' => $this->currentCode()])
            ->assertSessionHasErrors(['code' => 'Too many attempts. Please try again in 15 minutes.']);
        $this->assertNotLoggedIn();
    }

    #[DataProvider('challengeUris')]
    public function test_a_code_with_a_space_is_accepted(string $uri)
    {
        $this->startChallenge();

        $this->post($uri, ['code' => implode(' ', str_split($this->currentCode(), 3))])
            ->assertRedirect(backpack_url('dashboard'));

        $this->get('/admin/dashboard')->assertOk();
    }

    #[DataProvider('challengeUrisAndFields')]
    public function test_wrong_codes_on_either_path_share_one_count(string $uri, string $field)
    {
        $this->startChallenge();

        foreach (['/two-factor-challenge', '/admin/two-factor-challenge', $uri, $uri, $uri] as $path) {
            $this->post($path, [$field => '000 00x']);
        }

        $this->post($uri, ['code' => $this->currentCode()])
            ->assertSessionHasErrors(['code' => 'Too many attempts. Please try again in 15 minutes.']);
        $this->assertNotLoggedIn();
    }

    // #18

    public function test_the_challenge_works_when_the_app_has_its_own_two_factor_routes()
    {
        Route::post('/two-factor-challenge', fn () => 'app');
        Route::post('/two-factor/cancel', fn () => 'app');
        $this->startChallenge();

        $action = $this->formAction($this->get(route('two-factor.login'))->getContent());
        $this->assertSame(url('/admin/two-factor-challenge'), $action);
        $this->post($action, ['code' => $this->currentCode()])->assertRedirect(backpack_url('dashboard'));
        $this->get('/admin/dashboard')->assertOk();

        $this->post(route('twofactor.cancel'))->assertRedirect(route('admin.twofactor.index'));
    }

    public function test_the_cancel_route_is_under_the_admin_prefix()
    {
        $this->assertSame(url('/admin/two-factor/cancel'), route('twofactor.cancel'));
    }

    public function test_the_old_paths_still_work()
    {
        $this->assertSame(url('/two-factor-challenge'), route('two-factor.login.store'));
        $this->post('/two-factor/cancel')
            ->assertRedirect(route('admin.twofactor.index'))
            ->assertSessionHas('status', 'There is no unfinished 2FA setup to cancel.');
    }

    public function test_the_routes_work_without_an_admin_prefix()
    {
        // Old and new paths are then the same.
        $this->restartWith(['backpack.base.route_prefix' => '']);

        $this->assertSame(url('/two-factor/cancel'), route('twofactor.cancel'));
        $this->startChallenge();
        $this->get(route('two-factor.login'))->assertOk();
        $this->post(route('two-factor.store'), ['code' => $this->currentCode()]);
        $this->get(route('admin.twofactor.index'))->assertOk();
    }
}
