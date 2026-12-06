<?php
/**
 * Проверяет валидацию URL портфолио в заявке автора: разрешены только обычные HTTP/HTTPS ссылки, опасные схемы вроде javascript: отклоняются на сервере.
 */

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthorApplicationSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_portfolio_url_rejects_non_http_schemes(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'user'])->save();
        $this->assertSame('user', $user->fresh()->role);

        $this->actingAs($user)
            ->postJson('/api/auth/author-application', [
                'pen_name' => 'Safe Author',
                'portfolio_url' => 'javascript:alert(1)',
                'motivation' => 'I want to publish my work and share my stories with readers.',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('portfolio_url');
    }

    public function test_portfolio_url_accepts_https(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'user'])->save();
        $this->assertSame('user', $user->fresh()->role);

        $this->actingAs($user)
            ->postJson('/api/auth/author-application', [
                'pen_name' => 'Safe Author',
                'portfolio_url' => 'https://example.test/portfolio',
                'motivation' => 'I want to publish my work and share my stories with readers.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.portfolio_url', 'https://example.test/portfolio');
    }
    public function test_user_cannot_create_a_second_pending_author_application(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => 'user'])->save();
        $user->authorApplications()->create([
            'pen_name' => 'First Author',
            'motivation' => 'I want to publish my work and share my stories with readers.',
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->postJson('/api/auth/author-application', [
                'pen_name' => 'Second Author',
                'motivation' => 'I want to publish another story and share it with readers.',
            ])
            ->assertStatus(409)
            ->assertJsonPath('message', 'У тебя уже есть заявка на рассмотрении.');

        $this->assertDatabaseCount('author_applications', 1);
    }

}
