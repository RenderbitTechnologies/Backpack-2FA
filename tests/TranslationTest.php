<?php

namespace Renderbit\Backpack2fa\Tests;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Renderbit\Backpack2fa\Backpack2FAServiceProvider;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

class TranslationTest extends TestCase
{
    private const LANG = __DIR__.'/../resources/lang';

    /** Names of products, which stay the same in every language. */
    private const NAMES = [
        'Google Authenticator', 'Microsoft Authenticator', 'LastPass Authenticator', 'Authy', 'iOS', 'Android',
    ];

    private function english(): array
    {
        return Arr::dot(require self::LANG.'/en/messages.php');
    }

    /** Has characters that break the page if a view does not escape them. */
    private function translated(string $key): string
    {
        return "⟦\"'><b>{$key}⟧";
    }

    /** Switches to a language that has its own text for every key. */
    private function useMadeUpLanguage(): void
    {
        foreach (array_keys($this->english()) as $key) {
            Lang::addLines(["messages.{$key}" => $this->translated($key)], 'xx', 'backpack-2fa');
        }
        Lang::addLines(['validation.current_password' => '⟦validation⟧'], 'xx');
        $this->app->setLocale('xx');
    }

    private function logIn(bool $twoFactor): void
    {
        $user = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => bcrypt('password'),
        ]);

        if ($twoFactor) {
            $user->forceFill([
                'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
                'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            ])->save();
        }

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/admin/two-factor');
    }

    private function logInWithCode(): void
    {
        $this->logIn(true);
        $this->post(route('two-factor.store'), ['recovery_code' => 'recovery-code-1']);
    }

    private function page(TestResponse $response): DOMXPath
    {
        $document = new DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$response->assertOk()->getContent());

        return new DOMXPath($document);
    }

    /** Checks the part of the page that comes from this package. */
    private function assertNoFixedText(TestResponse $response): void
    {
        $page = $this->page($response);
        $root = '//div[h3[contains(@class, "mb-4")] or contains(@class, "login-card-body")]';
        $this->assertCount(1, $page->query($root));

        $texts = [];
        foreach (['//text()[not(ancestor::script or ancestor::code)]', '//@placeholder', '//@data-confirm', '//@title', '//@aria-label', '//@alt'] as $query) {
            foreach ($page->query($root.$query) as $node) {
                $texts[] = $node->nodeValue;
            }
        }
        $text = implode("\n", $texts);
        $this->assertStringContainsString('⟦', $text);

        $rest = str_replace(self::NAMES, '', preg_replace('/⟦[^⟧]*⟧/u', '', $text));
        $this->assertDoesNotMatchRegularExpression('/\pL/u', $rest);
    }

    // Pages

    public function test_the_settings_page_has_no_fixed_text()
    {
        $this->useMadeUpLanguage();
        $this->logIn(false);

        $this->assertNoFixedText($this->get('/admin/two-factor'));
    }

    public function test_the_settings_page_with_two_factor_on_has_no_fixed_text()
    {
        $this->useMadeUpLanguage();
        $this->logInWithCode();
        $this->post(route('admin.twofactor.disable'), ['current_password' => 'wrong']);

        $this->assertNoFixedText($this->get('/admin/two-factor')->assertSee('⟦validation⟧'));
    }

    public function test_the_setup_pages_have_no_fixed_text()
    {
        config(['backpack-2fa.required' => true]);
        $this->useMadeUpLanguage();
        $this->logIn(false);

        $this->assertNoFixedText($this->get(route('two-factor.setup')));

        $this->post(route('two-factor.setup.store'));
        $this->post(route('two-factor.setup.confirm'), ['code' => 'wrong']);
        $this->assertNoFixedText(
            $this->get(route('two-factor.setup'))->assertSee($this->translated('errors.invalid_code'))
        );
    }

    public function test_the_challenge_has_no_fixed_text()
    {
        $this->useMadeUpLanguage();
        $this->logIn(true);

        foreach (['code' => 'errors.invalid_code', 'recovery_code' => 'errors.invalid_recovery_code'] as $field => $key) {
            $this->post(route('two-factor.store'), [$field => 'wrong'])
                ->assertRedirect(route('two-factor.login'))
                ->assertSessionHasErrors([$field => $this->translated($key)]);
            $this->assertNoFixedText($this->get(route('two-factor.login'))->assertSee($this->translated($key)));
        }
    }

    public function test_the_confirm_questions_reach_the_script_unchanged()
    {
        $this->useMadeUpLanguage();
        $this->logInWithCode();

        $page = $this->page($this->get('/admin/two-factor'));

        foreach (['recovery' => 'settings.regenerate_confirm', 'disable' => 'settings.disable_confirm'] as $route => $key) {
            $button = $page->query('//button[@formaction="'.route("admin.twofactor.{$route}").'"]')->item(0);
            $this->assertSame($this->translated($key), $button->getAttribute('data-confirm'));
        }
    }

    // Messages

    public function test_the_messages_of_the_settings_are_translated()
    {
        $this->useMadeUpLanguage();
        $this->logInWithCode();
        $password = ['current_password' => 'password'];

        $this->post(route('two-factor.setup.store'))
            ->assertSessionHas('status', $this->translated('status.already_enabled'));
        $this->post(route('twofactor.cancel'))
            ->assertSessionHas('status', $this->translated('status.nothing_to_cancel'));
        $this->post(route('admin.twofactor.recovery'), $password)
            ->assertSessionHas('status', $this->translated('status.codes_regenerated'));
        $this->post(route('admin.twofactor.disable'), $password)
            ->assertSessionHas('status', $this->translated('status.disabled'));
        $this->post(route('admin.twofactor.disable'), $password)
            ->assertSessionHas('error', $this->translated('errors.not_enabled'));
        $this->post(route('two-factor.setup.store'));
        $this->post(route('twofactor.cancel'))
            ->assertSessionHas('status', $this->translated('status.setup_cancelled'));
    }

    public function test_the_message_after_the_setup_is_translated()
    {
        $this->useMadeUpLanguage();
        $this->logIn(false);
        $this->post(route('two-factor.setup.store'));
        $secret = $this->page($this->get(route('two-factor.setup')))->query('//*[@id="two-factor-key"]')->item(0)->textContent;

        $this->post(route('two-factor.setup.confirm'), ['code' => (new \PragmaRX\Google2FA\Google2FA())->getCurrentOtp($secret)])
            ->assertSessionHas('status', $this->translated('status.enabled'));
    }

    public function test_the_json_messages_are_translated()
    {
        $this->useMadeUpLanguage();

        // Backpack's own group would stop a guest before this middleware does.
        $this->app['router']->get('/guest', fn () => 'ok')->middleware(['web', 'twofactor']);
        $this->getJson('/guest')->assertUnauthorized()
            ->assertExactJson(['message' => $this->translated('errors.unauthenticated')]);

        config(['backpack-2fa.required' => true]);
        $this->logIn(false);
        $this->getJson('/admin/dashboard')->assertForbidden()
            ->assertJson(['message' => $this->translated('setup.required')]);

        User::first()->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')])->save();
        $this->getJson('/admin/dashboard')->assertStatus(423)
            ->assertJson(['message' => $this->translated('errors.code_required')]);

        $this->postJson(route('two-factor.store'))
            ->assertJsonValidationErrors(['code' => $this->translated('errors.blank_code')]);
        $this->postJson(route('two-factor.store'), ['code' => 'wrong'])
            ->assertJsonValidationErrors(['code' => $this->translated('errors.invalid_code')]);
        $this->postJson(route('two-factor.store'), ['recovery_code' => 'wrong'])
            ->assertJsonValidationErrors(['recovery_code' => $this->translated('errors.invalid_recovery_code')]);
    }

    #[DataProvider('locks')]
    public function test_the_lock_messages_use_the_plural_of_the_language(int $minutes, string $message)
    {
        config(['backpack-2fa.max_attempts' => 0, 'backpack-2fa.lock_minutes' => $minutes]);
        // Polish has three forms.
        Lang::addLines(['messages.errors.locked' => 'one :count|few :count|many :count'], 'pl', 'backpack-2fa');
        $this->app->setLocale('pl');
        $this->logIn(true);

        $this->postJson(route('two-factor.store'), ['code' => 'wrong'])->assertStatus(429)
            ->assertJsonValidationErrors(['code' => $message]);

        config(['backpack-2fa.max_attempts' => 5]);
        $this->travel(1)->hours();
        $this->post(route('two-factor.store'), ['recovery_code' => 'recovery-code-1']);
        config(['backpack-2fa.max_attempts' => 0]);
        $this->postJson(route('admin.twofactor.disable'), ['current_password' => 'wrong'])->assertStatus(429)
            ->assertJsonValidationErrors(['current_password' => $message]);
    }

    public static function locks(): array
    {
        return ['1 minute' => [1, 'one 1'], '2 minutes' => [2, 'few 2'], '15 minutes' => [15, 'many 15']];
    }

    // Language files

    public function test_the_code_uses_exactly_the_keys_of_the_language_file()
    {
        $used = [];
        foreach (['src', 'resources/views'] as $folder) {
            foreach ($this->app['files']->allFiles(__DIR__."/../{$folder}") as $file) {
                $code = $file->getContents();
                preg_match_all("/(?:Text|self)::(?:get|choice)\('([^']+)'/", $code, $matches);
                array_push($used, ...$matches[1]);

                // Every other use of the class would hide a key from this test.
                if ($file->getFilename() !== 'Text.php') {
                    $this->assertSame(
                        preg_match_all('/Text::(?!lockedFor\()/', $code),
                        count($matches[1]),
                        $file->getFilename()
                    );
                }
            }
        }

        $this->assertNotEmpty($used);
        $this->assertEqualsCanonicalizing(array_keys($this->english()), array_values(array_unique($used)));
    }

    public function test_an_app_can_publish_the_language_files()
    {
        $paths = ServiceProvider::pathsToPublish(Backpack2FAServiceProvider::class, 'lang');

        $this->assertSame([$this->app->langPath('vendor/backpack-2fa')], array_values($paths));
        $this->assertFileExists(array_keys($paths)[0].'/en/messages.php');
    }

    public function test_translations_by_english_sentence_keep_working()
    {
        Lang::addJsonPath(__DIR__.'/Fixtures/lang');
        $this->app->setLocale('xx');
        $this->logIn(true);

        $this->get(route('two-factor.login'))
            ->assertSeeInOrder(['json title', 'json code', 'json recovery', 'json verify', 'json back']);
        $this->post(route('two-factor.store'))->assertSessionHasErrors(['code' => 'json blank']);
        $this->post(route('two-factor.store'), ['code' => 'wrong'])
            ->assertSessionHasErrors(['code' => 'json wrong code']);
        $this->post(route('two-factor.store'), ['recovery_code' => 'wrong'])
            ->assertSessionHasErrors(['recovery_code' => 'json wrong recovery code']);
        $this->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'password']);
        $this->getJson('/admin/dashboard')->assertJson(['message' => 'json required']);
    }

    public function test_a_translation_of_a_key_wins_over_one_of_the_english_sentence()
    {
        Lang::addJsonPath(__DIR__.'/Fixtures/lang');
        $this->useMadeUpLanguage();
        $this->logIn(true);

        $this->get(route('two-factor.login'))
            ->assertSee($this->translated('challenge.verify'))->assertDontSee('json verify');
    }

    /** An app in one language may set it as the fallback too, so Laravel never looks at the English file. */
    public function test_missing_translations_show_english_whatever_the_fallback_language_is()
    {
        $this->app->setLocale('ja');
        Lang::setFallback('ja');
        config(['backpack-2fa.max_attempts' => 0]);
        $this->logIn(true);

        $this->get(route('two-factor.login'))->assertSee('Enter 6-digit code')->assertDontSee('backpack-2fa::');
        // Japanese has no plural, so its rule would pick "15 minute".
        $this->post(route('two-factor.store'), ['code' => 'wrong'])
            ->assertSessionHasErrors(['code' => 'Too many attempts. Please try again in 15 minutes.']);
    }

    /** Views that an app published before the package had language files. */
    public function test_published_views_with_fixed_text_still_work()
    {
        View::prependNamespace('backpack-2fa', __DIR__.'/Fixtures/published');
        $this->logIn(false);

        $this->get(route('two-factor.setup'))->assertOk()->assertSee('Published: Start setup');
        $this->post(route('twofactor.cancel'));
        $this->get('/admin/two-factor')->assertOk()
            ->assertSee('Published: Two-Factor Authentication')
            ->assertSee('There is no unfinished 2FA setup to cancel.');
    }
}
