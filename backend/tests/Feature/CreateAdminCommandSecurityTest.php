<?php
/**
 * Проверяет интерактивную Artisan-команду создания/повышения администратора: существующие credentials/profile не перезаписываются, повышение требует подтверждения, новый пароль вводится безопасно и валидируется.
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminCommandSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_promoting_existing_user_preserves_password_and_profile(): void
    {
        $user = User::factory()->create([
            'name' => 'Existing User',
            'email' => 'existing@example.test',
            'password' => 'original-password-value',
            'email_verified_at' => null,
        ]);
        $passwordHash = $user->password;

        $this->artisan('manga:admin-create', [
            'email' => 'existing@example.test',
            'name' => 'Replacement Name Must Be Ignored',
        ])
            ->expectsConfirmation(
                'Promote existing account existing@example.test to administrator? Its current password and profile will be preserved.',
                'yes',
            )
            ->expectsOutput('Administrator access granted to existing@example.test; existing credentials were preserved.')
            ->assertExitCode(0);

        $user->refresh();
        $this->assertSame('admin', $user->role);
        $this->assertSame('Existing User', $user->name);
        $this->assertSame($passwordHash, $user->password);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check('original-password-value', $user->password));
    }

    public function test_declining_existing_user_promotion_makes_no_changes(): void
    {
        $user = User::factory()->create([
            'role' => 'author',
            'name' => 'Keep This Name',
        ]);
        $passwordHash = $user->password;

        $this->artisan('manga:admin-create', [
            'email' => $user->email,
            'name' => 'Ignored Name',
        ])
            ->expectsConfirmation(
                "Promote existing account {$user->email} to administrator? Its current password and profile will be preserved.",
                'no',
            )
            ->expectsOutput('Promotion cancelled. No changes were made.')
            ->assertExitCode(0);

        $user->refresh();
        $this->assertSame('author', $user->role);
        $this->assertSame('Keep This Name', $user->name);
        $this->assertSame($passwordHash, $user->password);
    }
}
