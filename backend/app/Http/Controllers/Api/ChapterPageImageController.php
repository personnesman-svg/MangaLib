<?php
/**
 * Контролируемая раздача изображений глав. Нельзя отдавать эти файлы напрямую через
 * /storage: каждый endpoint проверяет роль/публикацию и 18+ gate до чтения с диска.
 * Для закрытых изображений отключён browser/proxy cache, чтобы не обходить проверку доступа.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChapterPage;
use App\Models\MangaChapter;
use App\Support\AgeGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Контроллер приватной выдачи page images для public, author и admin scope. */
class ChapterPageImageController extends Controller
{
    /** Публичный endpoint: глава и тайтл должны быть опубликованы; 18+ проверяется отдельно. */
    public function publicImage(Request $request, ChapterPage $page)
    {
        $chapter = $page->chapter()->with('title')->firstOrFail();
        abort_unless($chapter->is_published && $chapter->title->is_published, 404);

        if ($response = AgeGate::responseFor($request, (string) $chapter->title->age_rating)) {
            return $response;
        }

        return $this->stream($page);
    }

    /** Author endpoint: разрешает владельцу тайтла смотреть и неопубликованные страницы. */
    public function authorImage(Request $request, ChapterPage $page)
    {
        $chapter = $page->chapter()->with('title')->firstOrFail();
        abort_unless((int) $chapter->title->owner_user_id === (int) $request->user()->id, 404);

        if ($response = AgeGate::responseFor($request, (string) $chapter->title->age_rating)) {
            return $response;
        }

        return $this->stream($page);
    }

    /** Admin endpoint: доступ контролируется admin middleware на маршруте. */
    public function adminImage(Request $request, ChapterPage $page)
    {
        $chapter = $page->chapter()->with('title')->firstOrFail();

        if ($response = AgeGate::responseFor($request, (string) $chapter->title->age_rating)) {
            return $response;
        }

        return $this->stream($page);
    }

    /** Проверяет наличие файла и отдаёт его с запретом кеширования и content sniffing. */
    private function stream(ChapterPage $page)
    {
        $disk = Storage::disk('public');
        abort_unless($disk->exists($page->image_path), 404);

        return $disk->response($page->image_path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
