<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        return User::create([
            'name' => 'Usta',
            'username' => 'usta',
            'email' => 'usta@hesap.local',
            'password' => 'gizli-sifre-123',
        ]);
    }

    public function test_api_requires_authentication(): void
    {
        $this->getJson('/api/customers')->assertUnauthorized();
        $this->postJson('/api/customers', ['name' => 'X'])->assertUnauthorized();
        $this->getJson('/api/dashboard/stats')->assertUnauthorized();
        $this->getJson('/api/reports/monthly')->assertUnauthorized();
    }

    public function test_login_with_wrong_password_fails(): void
    {
        $this->makeUser();

        $this->postJson('/api/auth/login', ['username' => 'usta', 'password' => 'yanlis'])
            ->assertStatus(422)
            ->assertJsonPath('errors.username.0', 'Kullanıcı adı veya şifre hatalı.');
    }

    public function test_login_returns_token_that_unlocks_api(): void
    {
        $this->makeUser();

        $token = $this->postJson('/api/auth/login', [
            'username' => 'USTA ',
            'password' => 'gizli-sifre-123',
            'device_name' => 'test',
        ])->assertOk()
            ->assertJsonPath('user.username', 'usta')
            ->json('token');

        $this->withToken($token)->getJson('/api/customers')->assertOk();
        $this->withToken($token)->getJson('/api/auth/me')->assertJsonPath('username', 'usta');
    }

    public function test_logout_revokes_token(): void
    {
        $this->makeUser();
        $token = $this->postJson('/api/auth/login', ['username' => 'usta', 'password' => 'gizli-sifre-123'])->json('token');

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/customers')->assertUnauthorized();
    }

    public function test_login_is_rate_limited(): void
    {
        $this->makeUser();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', ['username' => 'usta', 'password' => 'yanlis'])->assertStatus(422);
        }

        $this->postJson('/api/auth/login', ['username' => 'usta', 'password' => 'gizli-sifre-123'])
            ->assertStatus(429);
    }

    public function test_create_user_command(): void
    {
        $this->artisan('hesap:user', ['username' => 'Kasa', '--password' => 'uzun-sifre-1', '--name' => 'Kasa'])
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['username' => 'kasa', 'name' => 'Kasa']);

        $this->artisan('hesap:user', ['username' => 'kasa', '--password' => 'kisa'])->assertFailed();
    }
}
