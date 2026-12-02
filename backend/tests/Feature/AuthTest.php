<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_creates_user_and_seeds_eight_categories(): void
    {
        $response = $this->spaJson('POST', '/api/v1/auth/signup', [
            'name' => 'Ada Lovelace',
            'email' => 'Ada@Example.com',
            'password' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('email', 'ada@example.com')
            ->assertJsonPath('name', 'Ada Lovelace');

        $user = User::query()->where('email', 'ada@example.com')->first();
        $this->assertNotNull($user);

        $categories = Category::query()->where('user_id', $user->id)->get();
        $this->assertCount(8, $categories);
        $this->assertCount(5, $categories->where('type', 'expense'));
        $this->assertCount(3, $categories->where('type', 'income'));
    }

    public function test_duplicate_email_returns_validation_error(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->spaJson('POST', '/api/v1/auth/signup', [
            'name' => 'Other',
            'email' => 'Taken@Example.com',
            'password' => 'password123',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed');
    }

    public function test_login_logout_and_me(): void
    {
        $user = User::factory()->create([
            'email' => 'user@example.com',
            'password' => 'password123',
        ]);

        $login = $this->spaJson('POST', '/api/v1/auth/login', [
            'email' => 'user@example.com',
            'password' => 'password123',
        ]);

        $login->assertOk()
            ->assertJsonPath('email', 'user@example.com');

        $me = $this->spaJson('GET', '/api/v1/auth/me');
        $me->assertOk()
            ->assertJsonPath('id', $user->id);

        $logout = $this->spaJson('POST', '/api/v1/auth/logout');
        $logout->assertOk();
        $logout->assertJsonPath('message', 'Logged out.');

        // Guard state can linger on the app singleton between HTTP calls in tests.
        $this->actingAsGuest();

        $this->spaJson('GET', '/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_wrong_password_returns_generic_error(): void
    {
        User::factory()->create([
            'email' => 'user@example.com',
            'password' => 'password123',
        ]);

        $response = $this->spaJson('POST', '/api/v1/auth/login', [
            'email' => 'user@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('error.message', 'Invalid email or password');
    }

    public function test_eleventh_login_attempt_is_rate_limited(): void
    {
        RateLimiter::clear('auth');

        User::factory()->create([
            'email' => 'limited@example.com',
            'password' => 'password123',
        ]);

        for ($i = 0; $i < 10; $i++) {
            $this->spaJson('POST', '/api/v1/auth/login', [
                'email' => 'limited@example.com',
                'password' => 'wrong-password',
            ])->assertUnprocessable();
        }

        $response = $this->spaJson('POST', '/api/v1/auth/login', [
            'email' => 'limited@example.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests');
    }

    public function test_can_update_name_and_password_and_delete_account(): void
    {
        $user = User::factory()->create([
            'name' => 'Old Name',
            'email' => 'deleteme@example.com',
            'password' => 'password123',
        ]);

        $this->actingAs($user);

        $this->spaJson('PATCH', '/api/v1/me', ['name' => 'New Name'])
            ->assertOk()
            ->assertJsonPath('name', 'New Name');

        $this->spaJson('POST', '/api/v1/me/password', [
            'current_password' => 'password123',
            'new_password' => 'newpassword123',
        ])->assertOk();

        $this->spaJson('DELETE', '/api/v1/me', [
            'password' => 'newpassword123',
        ])->assertOk();

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
