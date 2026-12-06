<?php
/**
 * Проверяет контракт читалки: GET возвращает страницы и существующий прогресс без записи, а отдельный POST сохраняет/обновляет позицию пользователя и ограничивает номер реальным числом страниц.
 */

namespace Tests\Feature;

use App\Models\ChapterPage;
use App\Models\MangaChapter;
use App\Models\MangaTitle;
use App\Models\ReadingProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReaderProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_getting_a_chapter_does_not_create_reading_progress(): void
    {
        $user = User::factory()->create();
        [$title, $chapter] = $this->publishedChapter('reader-get-read-only');
        $this->addPages($chapter, 2);

        $this->actingAs($user)
            ->getJson('/api/chapters/' . $chapter->id)
            ->assertOk()
            ->assertJsonPath('data.resume_page_number', 1);

        $this->assertDatabaseMissing('reading_progress', [
            'user_id' => $user->id,
            'manga_title_id' => $title->id,
        ]);
    }

    public function test_getting_a_chapter_reads_saved_progress_without_updating_it(): void
    {
        $user = User::factory()->create();
        [$title, $chapter] = $this->publishedChapter('reader-get-does-not-touch');
        $this->addPages($chapter, 3);

        $this->actingAs($user)
            ->postJson('/api/reader/progress', [
                'chapter_id' => $chapter->id,
                'page_number' => 99,
            ])
            ->assertOk();

        $progress = ReadingProgress::query()
            ->where('user_id', $user->id)
            ->where('manga_title_id', $title->id)
            ->firstOrFail();

        $this->assertSame(3, (int) $progress->page_number);
        $savedUpdatedAt = $progress->updated_at?->toISOString();
        $savedLastReadAt = $progress->last_read_at?->toISOString();

        $this->travel(5)->seconds();

        $this->actingAs($user)
            ->getJson('/api/chapters/' . $chapter->id)
            ->assertOk()
            ->assertJsonPath('data.resume_page_number', 3);

        $progress->refresh();
        $this->assertSame($savedUpdatedAt, $progress->updated_at?->toISOString());
        $this->assertSame($savedLastReadAt, $progress->last_read_at?->toISOString());
    }

    /** @return array{MangaTitle, MangaChapter} */
    private function publishedChapter(string $slug): array
    {
        $title = MangaTitle::create([
            'slug' => $slug,
            'name' => 'Reader test',
            'status' => 'ongoing',
            'is_published' => true,
            'age_rating' => 'all',
            'view_count' => 0,
        ]);

        $chapter = MangaChapter::create([
            'manga_title_id' => $title->id,
            'number' => 1,
            'is_published' => true,
            'published_at' => now(),
        ]);

        return [$title, $chapter];
    }

    private function addPages(MangaChapter $chapter, int $count): void
    {
        for ($number = 1; $number <= $count; $number++) {
            ChapterPage::create([
                'manga_chapter_id' => $chapter->id,
                'page_number' => $number,
                'image_path' => "chapters/{$chapter->id}/page-{$number}.webp",
            ]);
        }
    }
}
