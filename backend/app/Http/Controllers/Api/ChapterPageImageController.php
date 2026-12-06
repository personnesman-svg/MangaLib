<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChapterPage;
use App\Models\MangaChapter;
use App\Support\AgeGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ChapterPageImageController extends Controller
{
    public function publicImage(Request $request, ChapterPage $page)
    {
        $chapter = $page->chapter()->with('title')->firstOrFail();
        abort_unless($chapter->is_published && $chapter->title->is_published, 404);

        if ($response = AgeGate::responseFor($request, (string) $chapter->title->age_rating)) {
            return $response;
        }

        return $this->stream($page);
    }

    public function authorImage(Request $request, ChapterPage $page)
    {
        $chapter = $page->chapter()->with('title')->firstOrFail();
        abort_unless((int) $chapter->title->owner_user_id === (int) $request->user()->id, 404);

        if ($response = AgeGate::responseFor($request, (string) $chapter->title->age_rating)) {
            return $response;
        }

        return $this->stream($page);
    }

    public function adminImage(Request $request, ChapterPage $page)
    {
        $chapter = $page->chapter()->with('title')->firstOrFail();

        if ($response = AgeGate::responseFor($request, (string) $chapter->title->age_rating)) {
            return $response;
        }

        return $this->stream($page);
    }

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
