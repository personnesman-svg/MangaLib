<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MangaTitle;
use App\Support\AgeGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MangaCoverImageController extends Controller
{
    public function publicImage(Request $request, MangaTitle $title)
    {
        abort_unless($title->is_published, 404);

        if ($response = AgeGate::responseFor($request, (string) $title->age_rating)) {
            return $response;
        }

        return $this->stream($title);
    }

    public function authorImage(Request $request, MangaTitle $title)
    {
        abort_unless((int) $title->owner_user_id === (int) $request->user()->id, 404);

        if ($response = AgeGate::responseFor($request, (string) $title->age_rating)) {
            return $response;
        }

        return $this->stream($title);
    }

    public function adminImage(Request $request, MangaTitle $title)
    {
        if ($response = AgeGate::responseFor($request, (string) $title->age_rating)) {
            return $response;
        }

        return $this->stream($title);
    }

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
