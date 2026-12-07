<?php
/**
 * Проверяет согласованность метаданных тайтла после операций с главами: latest chapter берётся только из опубликованных глав, отображаемый номер нормализован, updated_at отражает изменение контента.
 */

namespace Tests\Feature;

use App\Models\MangaChapter;
use App\Models\MangaTitle;
use App\Models\ReadingProgress;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TitleMetadataTest extends TestCase
{
    use RefreshDatabase;

    public function test_chapter_decimal_numbers_are_rendered_without_insignificant_zeroes(): void
    {
        $this->assertSame('12', MangaChapter::formatNumber('12.000'));
        $this->assertSame('12.5', MangaChapter::formatNumber('12.500'));
        $this->assertSame('0.25', MangaChapter::formatNumber('0.250'));
    }

    public function test_admin_chapter_metadata_update_touches_parent_title(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();

        $title = $this->makeTitle('chapter-order', true);
        $chapter = MangaChapter::create([
            'manga_title_id' => $title->id,
            'number' => '12.000',
            'name' => 'Old chapter name',
            'is_published' => false,
        ]);

        $oldUpdatedAt = $title->fresh()->updated_at;
        $this->travel(2)->seconds();

        $this->actingAs($admin)
            ->putJson('/api/admin/chapters/' . $chapter->id, ['name' => 'New chapter name'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New chapter name');

        $this->assertTrue($title->fresh()->updated_at->gt($oldUpdatedAt));
    }

    public function test_title_detail_uses_normalized_latest_published_chapter_number(): void
    {
        $title = $this->makeTitle('latest-number', true);
        MangaChapter::create([
            'manga_title_id' => $title->id,
            'number' => '12.000',
            'is_published' => true,
            'published_at' => now(),
        ]);

        $this->getJson('/api/titles/' . $title->slug)
            ->assertOk()
            ->assertJsonPath('data.latest_chapter', '12')
            ->assertJsonPath('data.chapters.0.number', '12');
    }

    public function test_library_excludes_unpublished_titles_and_unpublished_chapters(): void
    {
        $user = User::factory()->create();

        $visibleTitle = $this->makeTitle('visible-title', true);
        $hiddenTitle = $this->makeTitle('hidden-title', false);
        $visibleWithDraftChapter = $this->makeTitle('visible-draft-chapter', true);

        $visibleChapter = MangaChapter::create([
            'manga_title_id' => $visibleTitle->id,
            'number' => '1.000',
            'is_published' => true,
            'published_at' => now(),
        ]);
        $hiddenTitleChapter = MangaChapter::create([
            'manga_title_id' => $hiddenTitle->id,
            'number' => '1.000',
            'is_published' => true,
            'published_at' => now(),
        ]);
        $draftChapter = MangaChapter::create([
            'manga_title_id' => $visibleWithDraftChapter->id,
            'number' => '1.000',
            'is_published' => false,
        ]);

        $user->bookmarks()->attach([
            $visibleTitle->id,
            $hiddenTitle->id,
            $visibleWithDraftChapter->id,
        ]);

        ReadingProgress::create([
            'user_id' => $user->id,
            'manga_title_id' => $visibleTitle->id,
            'manga_chapter_id' => $visibleChapter->id,
            'page_number' => 3,
            'last_read_at' => now(),
        ]);
        ReadingProgress::create([
            'user_id' => $user->id,
            'manga_title_id' => $hiddenTitle->id,
            'manga_chapter_id' => $hiddenTitleChapter->id,
            'page_number' => 1,
            'last_read_at' => now(),
        ]);
        ReadingProgress::create([
            'user_id' => $user->id,
            'manga_title_id' => $visibleWithDraftChapter->id,
            'manga_chapter_id' => $draftChapter->id,
            'page_number' => 1,
            'last_read_at' => now(),
        ]);

        $response = $this->actingAs($user)->getJson('/api/library')->assertOk();

        $this->assertCount(2, $response->json('bookmarks.data'));
        $bookmarkIds = collect($response->json('bookmarks.data'))->pluck('id')->sort()->values()->all();
        $this->assertSame(
            collect([$visibleTitle->id, $visibleWithDraftChapter->id])->sort()->values()->all(),
            $bookmarkIds
        );
        $this->assertCount(1, $response->json('history'));
        $this->assertSame($visibleTitle->id, $response->json('history.0.title.id'));
    }

    public function test_library_bookmarks_are_paginated(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 31) as $index) {
            $title = $this->makeTitle('library-pagination-' . $index, true);
            $user->bookmarks()->attach($title->id);
        }

        $firstPage = $this->actingAs($user)->getJson('/api/library?page=1')->assertOk();
        $firstPage->assertJsonPath('bookmarks.total', 31);
        $firstPage->assertJsonPath('bookmarks.per_page', 30);
        $this->assertCount(30, $firstPage->json('bookmarks.data'));

        $secondPage = $this->getJson('/api/library?page=2')->assertOk();
        $secondPage->assertJsonPath('bookmarks.current_page', 2);
        $this->assertCount(1, $secondPage->json('bookmarks.data'));
    }

    public function test_bookmark_status_endpoint_returns_only_the_requested_title_state(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $bookmarked = $this->makeTitle('bookmark-status-yes', true);
        $notBookmarked = $this->makeTitle('bookmark-status-no', true);
        $unpublished = $this->makeTitle('bookmark-status-hidden', false);

        $user->bookmarks()->attach($bookmarked->id);
        $otherUser->bookmarks()->attach($notBookmarked->id);

        $this->actingAs($user)
            ->getJson('/api/library/bookmarks/' . $bookmarked->id . '/status')
            ->assertOk()
            ->assertJsonPath('bookmarked', true);

        $this->actingAs($user)
            ->getJson('/api/library/bookmarks/' . $notBookmarked->id . '/status')
            ->assertOk()
            ->assertJsonPath('bookmarked', false);

        $this->actingAs($user)
            ->getJson('/api/library/bookmarks/' . $unpublished->id . '/status')
            ->assertNotFound();

    }

    public function test_unauthenticated_user_cannot_check_bookmark_status(): void
    {
        $title = $this->makeTitle('bookmark-status-auth-required', true);

        $this->getJson('/api/library/bookmarks/' . $title->id . '/status')
            ->assertUnauthorized();
    }

    private function makeTitle(string $slug, bool $published): MangaTitle
    {
        return MangaTitle::create([
            'slug' => $slug,
            'name' => str_replace('-', ' ', ucfirst($slug)),
            'status' => 'ongoing',
            'is_published' => $published,
            'age_rating' => 'all',
            'view_count' => 0,
        ]);
    }
}
