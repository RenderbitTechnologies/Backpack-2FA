<?php

namespace Renderbit\Backpack2fa\Tests;

use Backpack\CRUD\app\Http\Requests\AccountInfoRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Renderbit\Backpack2fa\Tests\Fixtures\FillableUser;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

/** Backpack's own account forms also check the current password. */
class AccountPasswordTest extends TestCase
{
    private const LOCKED = 'Too many attempts. Please try again in 15 minutes.';

    private User $user;

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set([
            'auth.providers.users.model' => FillableUser::class,
            'backpack.base.user_model_fqn' => FillableUser::class,
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser('admin@example.com');
        $this->logIn($this->user);
    }

    private function createUser(string $email): User
    {
        return FillableUser::create(['name' => 'Admin', 'email' => $email, 'password' => bcrypt('password')])->fresh();
    }

    private function logIn(User $user): void
    {
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'password']);
        $this->get('/admin/edit-account-info')->assertOk();
    }

    private function changePassword(mixed $password): TestResponse
    {
        return $this->from('/admin/edit-account-info')->post('/admin/change-password', [
            'old_password' => $password,
            'new_password' => 'new-password',
            'confirm_password' => 'new-password',
        ]);
    }

    private function changeEmail(mixed $password): TestResponse
    {
        return $this->from('/admin/edit-account-info')->post('/admin/edit-account-info', [
            'name' => 'Admin',
            'email' => 'new@example.com',
            'current_password' => $password,
        ]);
    }

    private function assertAccountUnchanged(): void
    {
        $user = $this->user->fresh();
        $this->assertSame('admin@example.com', $user->email);
        $this->assertTrue(Hash::check('password', $user->password));
    }

    public static function forms(): array
    {
        return [
            'change password' => ['changePassword', 'old_password'],
            'change email' => ['changeEmail', 'current_password'],
        ];
    }

    #[DataProvider('forms')]
    public function test_wrong_passwords_lock_the_form(string $submit, string $field)
    {
        if ($submit === 'changeEmail' && !method_exists(AccountInfoRequest::class, 'withValidator')) {
            $this->markTestSkipped('This version of Backpack changes the email without a password.');
        }

        for ($i = 0; $i < 5; $i++) {
            $this->$submit('wrong')->assertSessionHasErrors([$field => trans('backpack::base.old_password_incorrect')]);
        }

        $this->$submit('password')
            ->assertRedirect('/admin/edit-account-info')
            ->assertSessionHasErrors([$field => self::LOCKED]);
        $this->assertAccountUnchanged();
        $this->get('/admin/edit-account-info')->assertSee(self::LOCKED);

        // A new session and IP address do not help.
        $this->post('/admin/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9']);
        $this->logIn($this->user);
        $this->$submit('password')->assertSessionHasErrors([$field => self::LOCKED]);
        $this->assertAccountUnchanged();

        $this->travel(15 * 60 + 1)->seconds();
        $this->$submit('password')->assertSessionHasNoErrors();
    }

    public function test_the_forms_share_one_count_with_the_two_factor_settings()
    {
        $this->user->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP')])->save();
        $this->withSession(['auth.two_factor_verified' => [
            'user_id' => (string) $this->user->id,
            'secret' => hash('sha256', $this->user->two_factor_secret),
        ]]);

        $this->changePassword('wrong');
        $this->changePassword('wrong');
        $this->changeEmail('wrong');
        $this->changeEmail('wrong');
        $this->post('/admin/two-factor/disable', ['current_password' => 'wrong'])
            ->assertSessionHasErrors(['current_password' => trans('validation.current_password')]);

        $this->changePassword('password')->assertSessionHasErrors(['old_password' => self::LOCKED]);
        $this->changeEmail('password')->assertSessionHasErrors(['current_password' => self::LOCKED]);
        $this->post('/admin/two-factor/disable', ['current_password' => 'password'])
            ->assertSessionHasErrors(['current_password' => self::LOCKED]);
        $this->assertNotNull($this->user->fresh()->two_factor_secret);
    }

    public function test_the_lock_does_not_affect_other_users()
    {
        for ($i = 0; $i < 6; $i++) {
            $this->changePassword('wrong');
        }
        $this->post('/admin/logout');
        $other = $this->createUser('other@example.com');
        $this->logIn($other);

        $this->changePassword('password')->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-password', $other->fresh()->password));
    }

    public function test_a_correct_password_clears_earlier_wrong_ones()
    {
        for ($i = 0; $i < 4; $i++) {
            $this->changeEmail('wrong');
        }
        $this->changeEmail('password')->assertSessionHasNoErrors();
        for ($i = 0; $i < 4; $i++) {
            $this->changePassword('wrong');
        }

        $this->changePassword('password')->assertSessionHasNoErrors();
    }

    public function test_changing_only_the_name_needs_no_password_and_is_never_locked()
    {
        for ($i = 0; $i < 6; $i++) {
            $this->changePassword('wrong');
        }

        $this->post('/admin/edit-account-info', [
            'name' => 'New name',
            'email' => $this->user->email,
            'current_password' => '',
        ])->assertSessionHasNoErrors();

        $this->assertSame('New name', $this->user->fresh()->name);
    }

    public function test_a_json_request_gets_a_429_response()
    {
        for ($i = 0; $i < 5; $i++) {
            $this->changePassword('wrong');
        }

        $this->postJson('/admin/change-password', ['old_password' => 'password'])
            ->assertTooManyRequests()
            ->assertJsonValidationErrors(['old_password' => self::LOCKED]);
    }
}
