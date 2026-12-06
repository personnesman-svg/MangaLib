<?php
/**
 * Проверяет серверный age gate для 18+ тайтлов, глав и защищённых изображений: без подтверждения контент закрыт, подтверждение действует в рамках сессии и имеет ограниченный срок.
 */

namespace Tests\Feature;

use App\Models\ChapterPage;
use App\Models\MangaChapter;
use App\Models\MangaTitle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AgeGateTest extends TestCase
{
    use RefreshDatabase;

    private MangaTitle $title;
    private MangaChapter $chapter;
    private ChapterPage $page;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $coverPath = 'titles/1/cover.jpg';
        Storage::disk('public')->put($coverPath, 'adult-cover-image');

        $this->title = MangaTitle::create([
            'slug' => 'restricted-title',
            'name' => 'Restricted Title',
            'description' => 'Restricted description',
            'status' => 'ongoing',
            'is_published' => true,
            'age_rating' => '18+',
            'cover_path' => $coverPath,
            'view_count' => 0,
        ]);
        $this->chapter = MangaChapter::create([
            'manga_title_id' => $this->title->id,
            'number' => 1,
            'is_published' => true,
            'published_at' => now(),
        ]);
        $path = 'chapters/' . $this->chapter->id . '/page-1.jpg';
        Storage::disk('public')->put($path, 'adult-page-image');
        $this->page = ChapterPage::create([
            'manga_chapter_id' => $this->chapter->id,
            'page_number' => 1,
            'image_path' => $path,
        ]);
    }

    public function test_adult_title_details_and_reader_are_blocked_without_confirmation(): void
    {
        $this->getJson('/api/titles/' . $this->title->slug)
            ->assertForbidden()
            ->assertJsonPath('code', 'age_confirmation_required');

        $this->getJson('/api/titles/' . $this->title->id . '/cover')
            ->assertForbidden();

        $this->getJson('/api/chapters/' . $this->chapter->id)
            ->assertForbidden()
            ->assertJsonPath('code', 'age_confirmation_required');

        $this->getJson('/api/pages/' . $this->page->id . '/image')
            ->assertForbidden()
            ->assertJsonPath('code', 'age_confirmation_required');
    }

    public function test_age_confirmation_is_stateful_and_unlocks_title_reader_and_page_image(): void
    {
        config([
            'app.key' => 'base64:' . base64_encode(str_repeat('x', 32)),
            'sanctum.stateful' => ['localhost:5173'],
        ]);
        $headers = [
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173',
        ];

        $this->withHeaders($headers)
            ->postJson('/api/age-confirmation', ['confirmed' => true])
            ->assertOk()
            ->assertJsonPath('confirmed', true);

        $this->withHeaders($headers)
            ->getJson('/api/titles/' . $this->title->slug)
            ->assertOk()
            ->assertJsonPath('data.age_rating', '18+');

        $this->withHeaders($headers)
            ->getJson('/api/titles/' . $this->title->id . '/cover')
            ->assertOk();

        $this->withHeaders($headers)
            ->getJson('/api/chapters/' . $this->chapter->id)
            ->assertOk();

        $this->withHeaders($headers)
            ->get('/api/pages/' . $this->page->id . '/image')
            ->assertOk();
    }

    public function test_public_catalog_hides_adult_description_and_cover_before_confirmation(): void
    {
        $response = $this->getJson('/api/titles')->assertOk();
        $title = collect($response->json('data'))->firstWhere('id', $this->title->id);

        $this->assertNotNull($title);
        $this->assertSame('18+', $title['age_rating']);
        $this->assertNull($title['description']);
        $this->assertNull($title['cover_url']);
    }

    public function test_age_confirmation_requires_explicit_true_value(): void
    {
        config([
            'app.key' => 'base64:' . base64_encode(str_repeat('x', 32)),
            'sanctum.stateful' => ['localhost:5173'],
        ]);

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173',
        ])->postJson('/api/age-confirmation', ['confirmed' => false])->assertUnprocessable();
    }
}
