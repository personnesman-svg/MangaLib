<?php
/**
 * Проверяет публичную видимость комментариев, ownership edit/delete, выставление edited_at, административные фильтры и hide/show, а также физический cascade delete ответов при удалении родительского комментария.
 */

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\MangaTitle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommentManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $other;
    private MangaTitle $title;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->other = User::factory()->create();
        $this->title = MangaTitle::create([
            'slug' => 'comment-test',
            'name' => 'Comment Test',
            'status' => 'ongoing',
            'is_published' => true,
            'age_rating' => 'all',
            'view_count' => 0,
        ]);
    }

    public function test_owner_can_edit_own_comment_and_timestamp_is_set(): void
    {
        $comment = $this->makeComment($this->owner);

        $this->actingAs($this->owner)
            ->putJson("/api/comments/{$comment->id}", ['content' => 'Updated text'])
            ->assertOk()
            ->assertJsonPath('data.content', 'Updated text');

        $this->assertNotNull($comment->fresh()->edited_at);
    }

    public function test_user_cannot_edit_or_delete_another_users_comment(): void
    {
        $comment = $this->makeComment($this->owner);

        $this->actingAs($this->other)
            ->putJson("/api/comments/{$comment->id}", ['content' => 'Tampered'])
            ->assertForbidden();

        $this->actingAs($this->other)
            ->deleteJson("/api/comments/{$comment->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'content' => 'Original']);
    }

    public function test_owner_can_delete_parent_comment_and_database_cascades_replies(): void
    {
        $parent = $this->makeComment($this->owner);
        $reply = $this->title->comments()->create([
            'user_id' => $this->other->id,
            'parent_id' => $parent->id,
            'content' => 'Reply',
            'is_visible' => true,
        ]);

        $this->actingAs($this->owner)
            ->deleteJson("/api/comments/{$parent->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('comments', ['id' => $parent->id]);
        $this->assertDatabaseMissing('comments', ['id' => $reply->id]);
    }

    public function test_admin_can_filter_hide_and_delete_comments(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $comment = $this->makeComment($this->owner);

        $this->actingAs($admin)
            ->getJson('/api/admin/comments?is_visible=1')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->actingAs($admin)
            ->putJson("/api/admin/comments/{$comment->id}", ['is_visible' => false, 'content' => 'Moderated text'])
            ->assertOk()
            ->assertJsonPath('data.is_visible', false)
            ->assertJsonPath('data.content', 'Moderated text');

        $this->assertNotNull($comment->fresh()->edited_at);

        $this->getJson("/api/titles/{$this->title->id}/comments")
            ->assertOk()
            ->assertJsonCount(0, 'data.data');

        $this->assertDatabaseHas('comments', ['id' => $comment->id, 'is_visible' => 0, 'content' => 'Moderated text']);

        $this->actingAs($admin)
            ->deleteJson("/api/admin/comments/{$comment->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('comments', ['id' => $comment->id]);
    }

    public function test_non_admin_cannot_access_comment_moderation_endpoints(): void
    {
        $comment = $this->makeComment($this->owner);

        $this->actingAs($this->other)
            ->getJson('/api/admin/comments')
            ->assertForbidden();

        $this->actingAs($this->other)
            ->deleteJson("/api/admin/comments/{$comment->id}")
            ->assertForbidden();
    }



    public function test_owner_can_edit_own_reply_and_edited_timestamp_is_returned(): void
    {
        $parent = $this->makeComment($this->other);
        $reply = $this->title->comments()->create([
            'user_id' => $this->owner->id,
            'parent_id' => $parent->id,
            'content' => 'My original reply',
            'is_visible' => true,
        ]);

        $this->actingAs($this->owner)
            ->putJson("/api/comments/{$reply->id}", ['content' => 'My edited reply'])
            ->assertOk()
            ->assertJsonPath('data.content', 'My edited reply')
            ->assertJsonPath('data.edited_at', fn ($value) => !empty($value));

        $this->assertNotNull($reply->fresh()->edited_at);
    }

    private function makeComment(User $user): Comment
    {
        return $this->title->comments()->create([
            'user_id' => $user->id,
            'content' => 'Original',
            'is_visible' => true,
        ]);
    }
}
