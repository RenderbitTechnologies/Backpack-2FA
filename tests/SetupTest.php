<?php

namespace Renderbit\Backpack2fa\Tests;

use Illuminate\Encryption\Encrypter;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

class SetupTest extends TestCase
{
    private const PENDING = 'auth.two_factor_pending_setup';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser('admin@example.com');
        $this->logIn($this->user);
    }

    protected function tearDown(): void
    {
        Fortify::encryptUsing(null);

        parent::tearDown();
    }

    private function createUser(string $email): User
    {
        return User::create(['name' => 'Admin', 'email' => $email, 'password' => bcrypt('password')])->fresh();
    }

    private function logIn(User $user): TestResponse
    {
        return $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
    }

    private function pendingCode(): string
    {
        return app(Google2FA::class)->getCurrentOtp(
            Fortify::currentEncrypter()->decrypt(session(self::PENDING)['secret'])
        );
    }

    private function confirm(string $code): TestResponse
    {
        return $this->post(route('two-factor.setup.confirm'), ['code' => $code]);
    }

    private function assertNoTwoFactor(): void
    {
        $user = $this->user->fresh();
        $this->assertNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_recovery_codes);
        $this->assertNull($user->two_factor_confirmed_at);
    }

    /** Returns the QR code, so that a test can tell whether it stayed the same. */
    private function assertSetupPageIsComplete(): string
    {
        $response = $this->get(route('two-factor.setup'))->assertOk();
        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent());
        $page = new \DOMXPath($document);

        foreach (['two-factor.setup.confirm', 'twofactor.cancel'] as $route) {
            $form = '//form[@method="POST" and @action="'.route($route).'"]//input[@name="_token"]';
            $this->assertCount(1, $page->query($form), $route);
        }

        $qrCode = $page->query('//*[@id="two-factor-qr-code"]/*[local-name()="svg"]');
        $this->assertCount(1, $qrCode);

        return $document->saveXML($qrCode->item(0));
    }

    public static function startUris(): array
    {
        return ['setup page' => ['/admin/setup-two-factor'], 'settings page' => ['/admin/two-factor/enable']];
    }

    #[DataProvider('startUris')]
    public function test_setup_is_saved_only_after_a_correct_code(string $uri)
    {
        $this->post($uri)->assertRedirect(route('two-factor.setup'));
        $this->assertNoTwoFactor();

        $this->confirm($this->pendingCode())->assertRedirect(route('admin.twofactor.index'));

        $user = $this->user->fresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNotNull($user->two_factor_confirmed_at);
        $this->assertCount(8, $user->recoveryCodes());
        // This session has entered a code, so it is not asked for another.
        $this->get('/admin/two-factor')->assertOk()->assertSee('Download Codes');
        $this->post('/admin/two-factor/recovery-codes-download', ['current_password' => 'password'])->assertOk();
    }

    public function test_the_next_login_asks_for_a_code_after_setup()
    {
        $this->post(route('two-factor.setup'));
        $this->confirm($this->pendingCode());
        $this->post('/admin/logout');

        $this->logIn($this->user);
        $this->get('/admin/dashboard')->assertRedirect(route('two-factor.login'));
        // Fortify accepts each code once, so move on to the next one.
        $code = app(Google2FA::class)->oathTotp(
            Fortify::currentEncrypter()->decrypt($this->user->fresh()->two_factor_secret),
            app(Google2FA::class)->getTimestamp() + 1
        );
        $this->post('/two-factor-challenge', ['code' => $code]);

        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_a_reload_or_a_wrong_code_keeps_the_same_qr_code()
    {
        $this->post(route('two-factor.setup'));
        $qrCode = $this->assertSetupPageIsComplete();
        $this->assertSame($qrCode, $this->assertSetupPageIsComplete());

        $this->confirm('wrong')->assertRedirect(route('two-factor.setup'))->assertSessionHasErrors('code');
        $this->assertSame($qrCode, $this->assertSetupPageIsComplete());

        // Starting again must not void a code that was already scanned.
        $this->post(route('two-factor.setup'));
        $this->assertSame($qrCode, $this->assertSetupPageIsComplete());
        $this->assertNoTwoFactor();
    }

    public function test_the_setup_page_shows_the_key_and_a_link_for_phones()
    {
        config(['app.name' => 'Shop & "Co"']);
        $this->post(route('two-factor.setup'));
        $secret = Fortify::currentEncrypter()->decrypt(session(self::PENDING)['secret']);

        $document = new \DOMDocument();
        @$document->loadHTML($this->get(route('two-factor.setup'))->assertOk()->getContent());
        $page = new \DOMXPath($document);

        // Exactly the key, so that copying it adds no spaces.
        $this->assertSame($secret, $page->evaluate('string(//*[@id="two-factor-key"])'));
        $this->assertSame(
            app(Google2FA::class)->getQRCodeUrl('Shop & "Co"', $this->user->email, $secret),
            $page->evaluate('string(//a[@id="two-factor-link"]/@href)')
        );
    }

    public function test_an_abandoned_setup_does_not_lock_the_user_out()
    {
        $this->post(route('two-factor.setup'));
        $this->confirm('wrong');
        $this->get('/admin/dashboard')->assertOk();
        $this->post('/admin/logout');

        $this->logIn($this->user);

        $this->get('/admin/dashboard')->assertOk();
        $this->assertNoTwoFactor();
    }

    public function test_a_setup_can_be_cancelled()
    {
        $this->post(route('two-factor.setup'));

        $this->post(route('twofactor.cancel'))
            ->assertRedirect(route('admin.twofactor.index'))
            ->assertSessionHas('status', '2FA setup cancelled.');

        $this->assertNull(session(self::PENDING));
        $this->get(route('two-factor.setup'))->assertSee('Start setup');
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_confirming_without_a_pending_setup_changes_nothing()
    {
        $this->confirm('123456')->assertRedirect(route('two-factor.setup'));

        $this->assertNoTwoFactor();
    }

    public function test_an_empty_code_is_rejected()
    {
        $this->post(route('two-factor.setup'));

        $this->confirm('')->assertRedirect(route('two-factor.setup'))->assertSessionHasErrors('code');

        $this->assertNoTwoFactor();
    }

    public function test_a_code_may_contain_a_space()
    {
        $this->post(route('two-factor.setup'));

        $this->confirm(substr_replace($this->pendingCode(), ' ', 3, 0));

        $this->assertNotNull($this->user->fresh()->two_factor_secret);
    }

    public function test_a_stale_setup_cannot_replace_or_cancel_finished_two_factor()
    {
        $this->post(route('two-factor.setup'));
        $staleSession = session()->all();
        $this->confirm($this->pendingCode());
        $secret = $this->user->fresh()->two_factor_secret;

        $this->flushSession();
        $this->withSession($staleSession);
        $this->confirm($this->pendingCode())->assertRedirect(route('two-factor.login'));
        $this->post(route('twofactor.cancel'));

        $this->assertSame($secret, $this->user->fresh()->two_factor_secret);
    }

    public function test_a_setup_does_not_carry_over_to_another_user()
    {
        $this->post(route('two-factor.setup'));
        $code = $this->pendingCode();
        $other = $this->createUser('other@example.com');
        $this->app['auth']->forgetGuards();
        backpack_auth()->login($other);

        $this->get(route('two-factor.setup'))->assertSee('Start setup');
        $this->confirm($code);

        $this->assertNull($other->fresh()->two_factor_secret);
        $this->assertNoTwoFactor();
    }

    public function test_setup_works_with_an_encrypter_set_on_fortify()
    {
        Fortify::encryptUsing(new Encrypter(str_repeat('b', 32), 'AES-256-CBC'));
        $this->post(route('two-factor.setup'));
        $this->assertSetupPageIsComplete();
        $this->confirm($this->pendingCode());

        $this->assertCount(8, $this->user->fresh()->recoveryCodes());
        $codes = $this->post('/admin/two-factor/recovery-codes-download', ['current_password' => 'password'])->assertOk()->streamedContent();
        $this->assertSame($this->user->fresh()->recoveryCodes(), explode(PHP_EOL, trim($codes)));
    }

    public function test_the_secret_is_encrypted_in_the_session()
    {
        $this->post(route('two-factor.setup'));

        $secret = Fortify::currentEncrypter()->decrypt(session(self::PENDING)['secret']);

        $this->assertStringNotContainsString($secret, json_encode(session()->all()));
    }

    public static function setupPosts(): array
    {
        return [['two-factor.setup.confirm'], ['twofactor.cancel']];
    }

    #[DataProvider('setupPosts')]
    public function test_finishing_and_cancelling_require_a_csrf_token(string $route)
    {
        // Laravel skips the CSRF check while the environment is "testing".
        $this->app['env'] = 'local';

        $this->post(route($route))->assertStatus(419);
    }
}
