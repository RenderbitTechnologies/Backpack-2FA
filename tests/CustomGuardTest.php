<?php

namespace Renderbit\Backpack2fa\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PragmaRX\Google2FA\Google2FA;
use Renderbit\Backpack2fa\Tests\Fixtures\Admin;
use Renderbit\Backpack2fa\Tests\Fixtures\User;

/** Backpack runs on a guard whose model is not the "backpack" guard's model. */
class CustomGuardTest extends TestCase
{
    private const ADMIN_SECRET = 'JBSWY3DPEHPK3PXP';

    private const USER_SECRET = 'NEWSECRETNEWSECR';

    protected function defineEnvironment($app)
    {
        parent::defineEnvironment($app);

        $app['config']->set([
            'backpack.base.guard' => 'admins',
            'auth.guards.admins' => ['driver' => 'session', 'provider' => 'admins'],
            'auth.providers.admins' => ['driver' => 'eloquent', 'model' => Admin::class],
        ]);
    }

    protected function defineDatabaseMigrations()
    {
        parent::defineDatabaseMigrations();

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
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Both get ID 1, each in their own table.
        $this->create(User::class, 'user@example.com', self::USER_SECRET);
        $this->create(Admin::class, 'admin@example.com', self::ADMIN_SECRET);

        $this->post('/admin/login', ['email' => 'admin@example.com', 'password' => 'password']);
        $this->get('/admin/dashboard')->assertRedirect(route('two-factor.login'));
    }

    private function create(string $model, string $email, string $secret): void
    {
        $model::create([
            'name' => 'Name',
            'email' => $email,
            'password' => bcrypt('password'),
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode([])),
        ]);
    }

    private function submitCodeFor(string $secret): void
    {
        $this->post('/two-factor-challenge', ['code' => app(Google2FA::class)->getCurrentOtp($secret)]);
    }

    public function test_an_admin_can_log_in_with_their_own_code()
    {
        $this->submitCodeFor(self::ADMIN_SECRET);

        $this->get('/admin/dashboard')->assertOk();
        $this->assertInstanceOf(Admin::class, backpack_user());
    }

    public function test_the_code_of_a_user_in_another_table_is_rejected()
    {
        $this->submitCodeFor(self::USER_SECRET);

        $this->get('/admin/dashboard')->assertRedirect(backpack_url('login'));
    }
}
