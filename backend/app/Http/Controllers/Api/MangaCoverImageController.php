<?php
/**
 * Выдача обложек через API вместо прямого публичного /storage URL.
 * Public scope требует опубликованный тайтл; author/admin scopes проверяются middleware
 * и ownership. AgeGate выполняется и здесь, независимо от того, был ли открыт JSON.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MangaTitle;
use App\Support\AgeGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Контроллер защищённой выдачи cover images. */
class MangaCoverImageController extends Controller
{
    /** Публичная обложка существует только для опубликованного тайтла. */
    public function publicImage(Request $request, MangaTitle $title)
    {
        abort_unless($title->is_published, 404);

        if ($response = AgeGate::responseFor($request, (string) $title->age_rating)) {
            return $response;
        }

        return $this->stream($title);
    }

    /** Автор может получить обложку своего тайтла на любой стадии модерации. */
    public function authorImage(Request $request, MangaTitle $title)
    {
        abort_unless((int) $title->owner_user_id === (int) $request->user()->id, 404);

        if ($response = AgeGate::responseFor($request, (string) $title->age_rating)) {
            return $response;
        }

        return $this->stream($title);
    }

    /** Администраторский endpoint обслуживает также черновики после admin middleware. */
    public function adminImage(Request $request, MangaTitle $title)
    {
        if ($response = AgeGate::responseFor($request, (string) $title->age_rating)) {
            return $response;
        }

        return $this->stream($title);
    }

    /** Не раскрывает внутренний storage path; отдаёт файл с private/no-store и nosniff. */
    private function stream(MangaTitle $title)
    {
        abort_unless($title->cover_path, 404);

        $disk = Storage::disk('public');
        abort_unless($disk->exists($title->cover_path), 404);

        return $disk->response($title->cover_path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
