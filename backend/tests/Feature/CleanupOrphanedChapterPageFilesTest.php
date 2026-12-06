<?php
/**
 * Проверяет плановую очистку файлов страниц без ссылки в chapter_pages: старые orphan-файлы удаляются, недавние и используемые записи сохраняются, dry-run не меняет storage.
 */

namespace Tests\Feature;

use App\Models\ChapterPage;
use App\Models\MangaChapter;
use App\Models\MangaTitle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CleanupOrphanedChapterPageFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_deletes_old_orphans_but_keeps_referenced_and_recent_files(): void
    {
        Storage::fake('public');

        $title = MangaTitle::create([
            'slug' => 'cleanup-title',
            'name' => 'Cleanup Title',
            'status' => 'ongoing',
            'is_published' => false,
            'age_rating' => 'all',
            'view_count' => 0,
        ]);
        $chapter = MangaChapter::create([
            'manga_title_id' => $title->id,
            'number' => 1,
            'is_published' => false,
        ]);

        $orphan = 'chapters/' . $chapter->id . '/orphan.jpg';
        $referenced = 'chapters/' . $chapter->id . '/referenced.jpg';
        $recent = 'chapters/' . $chapter->id . '/recent.jpg';

        Storage::disk('public')->put($orphan, 'orphan');
        Storage::disk('public')->put($referenced, 'referenced');
        Storage::disk('public')->put($recent, 'recent');

        ChapterPage::create([
            'manga_chapter_id' => $chapter->id,
            'page_number' => 1,
            'image_path' => $referenced,
        ]);

        Carbon::setTestNow(now()->addDays(2));
        touch(Storage::disk('public')->path($recent), Carbon::now()->timestamp);
        try {
            $this->artisan('manga:cleanup-orphaned-pages --older-than=24')
                ->assertExitCode(0);

            Storage::disk('public')->assertMissing($orphan);
            Storage::disk('public')->assertExists($referenced);
            Storage::disk('public')->assertExists($recent);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_dry_run_does_not_delete_orphan_files(): void
    {
        Storage::fake('public');
        $path = 'chapters/999/orphan.jpg';
        Storage::disk('public')->put($path, 'orphan');

        Carbon::setTestNow(now()->addDays(2));
        try {
            $this->artisan('manga:cleanup-orphaned-pages --older-than=24 --dry-run')
                ->assertExitCode(0);
            Storage::disk('public')->assertExists($path);
        } finally {
            Carbon::setTestNow();
        }
    }
}
