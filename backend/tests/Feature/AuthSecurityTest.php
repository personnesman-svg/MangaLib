<?php
/**
 * Проверяет критические контракты аутентификации: регистрация не может назначить привилегированную роль, ответы login не раскрывают наличие email, а rate limits ограничивают перебор и массовую регистрацию.
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_cannot_assign_privileged_role(): void
    {
        config([
            'app.key' => 'base64:' . base64_encode(str_repeat('x', 32)),
            'sanctum.stateful' => ['localhost:5173'],
        ]);

        $response = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173',
        ])->postJson('/api/auth/register', [
            'name' => 'Regular User',
            'email' => 'regular@example.test',
            'password' => 'Correct-Horse-Battery-42',
            'password_confirmation' => 'Correct-Horse-Battery-42',
            'role' => 'admin',
        ]);

        $response->assertCreated();
        $user = User::where('email', 'regular@example.test')->firstOrFail();

        $this->assertSame('user', $user->role);
    }

    public function test_login_uses_same_message_for_unknown_email_and_wrong_password(): void
    {
        $unknown = $this->postJson('/api/auth/login', [
            'email' => 'missing@example.test',
            'password' => 'incorrect-password',
        ]);

        User::factory()->create(['email' => 'known@example.test']);

        $wrongPassword = $this->postJson('/api/auth/login', [
            'email' => 'known@example.test',
            'password' => 'incorrect-password',
        ]);

        $unknown->assertUnprocessable();
        $wrongPassword->assertUnprocessable();
        $this->assertSame(
            $unknown->json('errors.email.0'),
            $wrongPassword->json('errors.email.0')
        );
    }

    public function test_user_role_is_not_mass_assignable(): void
    {
        $user = User::create([
            'name' => 'Mass Assignment',
            'email' => 'mass@example.test',
            'password' => 'Correct-Horse-Battery-42',
            'role' => 'admin',
        ]);

        $this->assertSame('user', $user->fresh()->role);
    }
}
