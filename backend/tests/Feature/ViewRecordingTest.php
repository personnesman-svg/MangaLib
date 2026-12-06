<?php

namespace Tests\Feature;

use App\Models\MangaTitle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ViewRecordingTest extends TestCase
{
    use RefreshDatabase;

    private MangaTitle $title;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->title = MangaTitle::create([
            'slug' => 'view-test',
            'name' => 'View Test',
            'status' => 'ongoing',
            'is_published' => true,
            'age_rating' => 'all',
            'view_count' => 0,
        ]);
    }

    public function test_guest_views_are_deduplicated_by_hashed_ip_for_six_hours(): void
    {
        $uri = "/api/titles/{$this->title->id}/view";

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->postJson($uri)
            ->assertOk()
            ->assertJsonPath('counted', true);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->postJson($uri)
            ->assertOk()
            ->assertJsonPath('counted', false);

        $this->assertSame(1, (int) $this->title->fresh()->view_count);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
            ->postJson($uri)
            ->assertOk()
            ->assertJsonPath('counted', true);

        $this->assertSame(2, (int) $this->title->fresh()->view_count);
    }

    public function test_authenticated_user_view_is_counted_once_for_the_same_title(): void
    {
        $user = User::factory()->create();
        $uri = "/api/titles/{$this->title->id}/view";

        $this->actingAs($user)->postJson($uri)->assertOk()->assertJsonPath('counted', true);
        $this->actingAs($user)->postJson($uri)->assertOk()->assertJsonPath('counted', false);

        $this->assertSame(1, (int) $this->title->fresh()->view_count);
    }

    public function test_unpublished_title_cannot_record_a_view(): void
    {
        $this->title->update(['is_published' => false]);

        $this->postJson("/api/titles/{$this->title->id}/view")->assertNotFound();
        $this->assertSame(0, (int) $this->title->fresh()->view_count);
    }

    public function test_loading_title_details_does_not_increment_the_counter(): void
    {
        $this->getJson('/api/titles/' . $this->title->slug)->assertOk();

        $this->assertSame(0, (int) $this->title->fresh()->view_count);
    }
}
