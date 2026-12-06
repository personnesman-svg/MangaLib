<?php
/**
 * Проверяет жизненный цикл страниц главы: ownership автора, полный набор ID при reorder, непрерывную нумерацию, сохранение порядка upload, замену/удаление файлов и автоматическое снятие публикации после авторских изменений.
 */

namespace Tests\Feature;

use App\Models\ChapterPage;
use App\Models\MangaChapter;
use App\Models\MangaTitle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ChapterPageManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $author;
    private MangaTitle $title;
    private MangaChapter $chapter;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $this->author = User::factory()->create();
        $this->author->forceFill(['role' => 'author'])->save();

        $this->title = MangaTitle::create([
            'owner_user_id' => $this->author->id,
            'slug' => 'page-management',
            'name' => 'Page Management',
            'status' => 'ongoing',
            'is_published' => true,
            'age_rating' => 'all',
            'view_count' => 0,
        ]);

        $this->chapter = MangaChapter::create([
            'manga_title_id' => $this->title->id,
            'number' => 1,
            'is_published' => true,
            'published_at' => now(),
        ]);
    }

    public function test_author_can_reorder_all_pages_and_published_chapter_is_unpublished(): void
    {
        $first = $this->makePage(1);
        $second = $this->makePage(2);
        $third = $this->makePage(3);

        $this->actingAs($this->author)
            ->putJson("/api/author/chapters/{$this->chapter->id}/pages/reorder", [
                'order' => [
                    ['id' => $third->id, 'page_number' => 1],
                    ['id' => $first->id, 'page_number' => 2],
                    ['id' => $second->id, 'page_number' => 3],
                ],
            ])
            ->assertOk();

        $orderedIds = $this->chapter->pages()->orderBy('page_number')->pluck('id')->all();
        $this->assertSame([$third->id, $first->id, $second->id], $orderedIds);
        $this->assertSame([1, 2, 3], $this->chapter->pages()->orderBy('page_number')->pluck('page_number')->all());
        $this->assertFalse($this->chapter->fresh()->is_published);
        $this->assertNull($this->chapter->fresh()->published_at);
    }

    public function test_reorder_rejects_foreign_or_partial_page_ids(): void
    {
        $first = $this->makePage(1);
        $second = $this->makePage(2);

        $otherChapter = MangaChapter::create([
            'manga_title_id' => $this->title->id,
            'number' => 2,
            'is_published' => false,
        ]);
        $foreign = ChapterPage::create([
            'manga_chapter_id' => $otherChapter->id,
            'page_number' => 1,
            'image_path' => "chapters/{$otherChapter->id}/foreign.jpg",
        ]);

        $this->actingAs($this->author)
            ->putJson("/api/author/chapters/{$this->chapter->id}/pages/reorder", [
                'order' => [['id' => $first->id], ['id' => $foreign->id]],
            ])
            ->assertUnprocessable();

        $this->actingAs($this->author)
            ->putJson("/api/author/chapters/{$this->chapter->id}/pages/reorder", [
                'order' => [['id' => $first->id]],
            ])
            ->assertUnprocessable();

        $this->assertSame([1, 2], $this->chapter->pages()->orderBy('page_number')->pluck('page_number')->all());
        $this->assertDatabaseHas('chapter_pages', ['id' => $second->id]);
    }

    public function test_author_cannot_manage_pages_for_another_authors_chapter(): void
    {
        $this->makePage(1);
        $otherAuthor = User::factory()->create();
        $otherAuthor->forceFill(['role' => 'author'])->save();

        $this->actingAs($otherAuthor)
            ->getJson("/api/author/chapters/{$this->chapter->id}/pages")
            ->assertNotFound();

        $this->actingAs($otherAuthor)
            ->deleteJson("/api/author/chapters/{$this->chapter->id}/pages/1")
            ->assertNotFound();
    }

    public function test_deleting_a_page_normalizes_remaining_page_numbers(): void
    {
        $first = $this->makePage(1);
        $middle = $this->makePage(2);
        $last = $this->makePage(3);

        Storage::disk('public')->put($middle->image_path, 'middle-image');

        $this->actingAs($this->author)
            ->deleteJson("/api/author/chapters/{$this->chapter->id}/pages/{$middle->id}")
            ->assertNoContent();

        $this->assertSame([1, 2], $this->chapter->pages()->orderBy('page_number')->pluck('page_number')->all());
        $this->assertSame([$first->id, $last->id], $this->chapter->pages()->orderBy('page_number')->pluck('id')->all());
        Storage::disk('public')->assertMissing($middle->image_path);
        $this->assertFalse($this->chapter->fresh()->is_published);
    }



    public function test_author_upload_batch_preserves_selected_file_order_and_contiguous_numbers(): void
    {
        $first = UploadedFile::fake()->image('page-a.png', 101, 80);
        $second = UploadedFile::fake()->image('page-b.png', 202, 80);
        $third = UploadedFile::fake()->image('page-c.png', 303, 80);

        $this->actingAs($this->author)
            ->post("/api/author/titles/{$this->title->id}/chapters", [
                'number' => 2,
                'pages' => [$first, $second, $third],
            ])
            ->assertCreated();

        $createdChapter = MangaChapter::query()
            ->where('manga_title_id', $this->title->id)
            ->where('number', 2)
            ->firstOrFail();
        $pages = $createdChapter->pages()->orderBy('page_number')->get();

        $this->assertSame([1, 2, 3], $pages->pluck('page_number')->all());
        $widths = $pages->map(
            fn (ChapterPage $page) => getimagesize(Storage::disk('public')->path($page->image_path))[0]
        )->all();
        $this->assertSame([101, 202, 303], $widths);
    }

    public function test_author_can_replace_page_and_published_chapter_is_unpublished(): void
    {
        $page = $this->makePage(1);
        $oldPath = $page->image_path;
        $replacement = UploadedFile::fake()->image('replacement.png', 44, 60);

        $this->actingAs($this->author)
            ->put("/api/author/chapters/{$this->chapter->id}/pages/{$page->id}", [
                'image' => $replacement,
            ])
            ->assertOk()
            ->assertJsonPath('data.page_number', 1);

        $updated = $page->fresh();
        $this->assertSame(1, (int) $updated->page_number);
        $this->assertNotSame($oldPath, $updated->image_path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($updated->image_path);
        $this->assertFalse($this->chapter->fresh()->is_published);
    }

    public function test_admin_can_replace_any_page_without_unpublishing_chapter(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $page = $this->makePage(1);
        $replacement = UploadedFile::fake()->image('admin-replacement.png', 48, 64);

        $this->actingAs($admin)
            ->put("/api/admin/chapters/{$this->chapter->id}/pages/{$page->id}", [
                'image' => $replacement,
            ])
            ->assertOk()
            ->assertJsonPath('data.page_number', 1);

        $this->assertTrue($this->chapter->fresh()->is_published);
        Storage::disk('public')->assertMissing($page->image_path);
        Storage::disk('public')->assertExists($page->fresh()->image_path);
    }

    public function test_admin_moderation_queue_lists_only_unpublished_author_chapters_with_pages(): void
    {
        $this->chapter->update(['is_published' => false]);
        $this->makePage(1);

        $draftWithoutPages = MangaChapter::create([
            'manga_title_id' => $this->title->id,
            'number' => 2,
            'is_published' => false,
        ]);

        $published = MangaChapter::create([
            'manga_title_id' => $this->title->id,
            'number' => 3,
            'is_published' => true,
            'published_at' => now(),
        ]);
        ChapterPage::create([
            'manga_chapter_id' => $published->id,
            'page_number' => 1,
            'image_path' => "chapters/{$published->id}/page.webp",
        ]);

        $adminOwnedTitle = MangaTitle::create([
            'slug' => 'admin-owned',
            'name' => 'Admin Owned',
            'status' => 'ongoing',
            'is_published' => false,
            'age_rating' => 'all',
            'view_count' => 0,
        ]);
        $adminDraft = MangaChapter::create([
            'manga_title_id' => $adminOwnedTitle->id,
            'number' => 1,
            'is_published' => false,
        ]);
        ChapterPage::create([
            'manga_chapter_id' => $adminDraft->id,
            'page_number' => 1,
            'image_path' => "chapters/{$adminDraft->id}/page.webp",
        ]);

        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $this->actingAs($admin)
            ->getJson('/api/admin/moderation/chapters?search=Page')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $this->chapter->id)
            ->assertJsonPath('data.0.title.owner_user_id', $this->author->id)
            ->assertJsonPath('data.0.owner.email', $this->author->email)
            ->assertJsonPath('data.0.pages_count', 1);

        $this->assertDatabaseHas('manga_chapters', ['id' => $draftWithoutPages->id]);
    }

    public function test_non_admin_cannot_access_chapter_moderation_queue(): void
    {
        $this->actingAs($this->author)
            ->getJson('/api/admin/moderation/chapters')
            ->assertForbidden();
    }

    private function makePage(int $number): ChapterPage
    {
        $path = "chapters/{$this->chapter->id}/page-{$number}.jpg";
        Storage::disk('public')->put($path, "page-{$number}");

        return ChapterPage::create([
            'manga_chapter_id' => $this->chapter->id,
            'page_number' => $number,
            'image_path' => $path,
        ]);
    }
}
