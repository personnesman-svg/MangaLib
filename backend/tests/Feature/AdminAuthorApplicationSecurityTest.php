<?php
/**
 * Проверяет административное решение по заявке автора: обычный user повышается до author, существующие admin/author не должны понижаться, повторная обработка закрытой заявки отклоняется. Эти сценарии защищают привилегии и повторное применение решения.
 */

namespace Tests\Feature;

use App\Models\AuthorApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthorApplicationSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_approving_admins_own_application_never_demotes_admin_role(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $application = $this->makeApplication($admin);

        $this->actingAs($admin)
            ->postJson("/api/admin/author-applications/{$application->id}/review", [
                'status' => 'approved',
                'admin_note' => 'Approved for author access.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertSame('admin', $admin->fresh()->role);
        $this->assertDatabaseHas('author_applications', [
            'id' => $application->id,
            'status' => 'approved',
            'reviewed_by' => $admin->id,
        ]);
    }

    public function test_approving_regular_user_promotes_user_to_author(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $applicant = User::factory()->create();
        $application = $this->makeApplication($applicant);

        $this->actingAs($admin)
            ->postJson("/api/admin/author-applications/{$application->id}/review", [
                'status' => 'approved',
            ])
            ->assertOk();

        $this->assertSame('author', $applicant->fresh()->role);
    }

    public function test_reviewed_application_cannot_be_processed_twice(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $applicant = User::factory()->create();
        $application = $this->makeApplication($applicant);

        $this->actingAs($admin)
            ->postJson("/api/admin/author-applications/{$application->id}/review", [
                'status' => 'rejected',
            ])
            ->assertOk();

        $this->actingAs($admin)
            ->postJson("/api/admin/author-applications/{$application->id}/review", [
                'status' => 'approved',
            ])
            ->assertStatus(409);

        $this->assertSame('user', $applicant->fresh()->role);
        $this->assertSame('rejected', $application->fresh()->status);
    }

    private function makeApplication(User $user): AuthorApplication
    {
        return AuthorApplication::create([
            'user_id' => $user->id,
            'pen_name' => 'Applicant',
            'motivation' => 'I want to publish my own manga.',
            'status' => 'pending',
        ]);
    }
}
