<?php
/**
 * Проверяет, что публичные read endpoints подключены к отдельным лимитам,
 * а выдача страниц имеет более высокий лимит для нормального чтения манги.
 */

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PublicReadRateLimitTest extends TestCase
{
    public function test_public_json_endpoints_use_the_public_read_limiter(): void
    {
        foreach ([
            '/api/genres',
            '/api/titles',
            '/api/titles/example-title',
            '/api/titles/1/comments',
            '/api/chapters/1',
        ] as $uri) {
            $route = app('router')->getRoutes()->match(Request::create($uri, 'GET'));

            $this->assertContains('throttle:public-read', $route->gatherMiddleware(), $uri);
        }
    }

    public function test_public_image_endpoints_use_the_separate_image_limiter(): void
    {
        foreach ([
            '/api/pages/1/image',
            '/api/titles/1/cover',
        ] as $uri) {
            $route = app('router')->getRoutes()->match(Request::create($uri, 'GET'));

            $this->assertContains('throttle:public-images', $route->gatherMiddleware(), $uri);
        }
    }

    public function test_image_limiter_allows_more_requests_than_general_public_api(): void
    {
        $request = Request::create('/api/titles', 'GET');
        $readLimit = RateLimiter::limiter('public-read')($request);
        $imageLimit = RateLimiter::limiter('public-images')($request);

        $this->assertSame(300, $readLimit->maxAttempts);
        $this->assertSame(600, $imageLimit->maxAttempts);
    }
}
