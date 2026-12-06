<?php
/**
 * Назначение: API личной библиотеки: возвращает закладки и историю, добавляет тайтл в закладки и удаляет закладку.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MangaTitle;
use Illuminate\Http\Request;

/** Контроллер личной библиотеки пользователя. */
class LibraryController extends Controller
{
    /**
     * Собирает закладки и последние 100 записей истории чтения текущего пользователя.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        // AUDIT: BE-07 — закладки и история ниже не фильтруются по is_published, поэтому могут ссылаться на снятый тайтл.
        $bookmarks = $user->bookmarks()->where('is_published', true)->with('genres:id,name,slug')->withMax(['chapters as latest_chapter_number' => fn ($query) => $query->where('is_published', true)], 'number')->orderByDesc('manga_titles.updated_at')->get();
        $history = $user->readingProgress()->whereHas('title', fn ($query) => $query->where('is_published', true))->whereHas('chapter', fn ($query) => $query->where('is_published', true))->with(['title:id,slug,name,cover_path,status', 'chapter:id,number,name'])->orderByDesc('last_read_at')->limit(100)->get()->map(fn ($progress) => [
            'title' => [
                'id' => $progress->title->id, 'slug' => $progress->title->slug, 'name' => $progress->title->name,
                'cover_url' => $progress->title->cover_path ? asset('storage/' . $progress->title->cover_path) : null,
            ],
            'chapter' => $progress->chapter ? ['id' => $progress->chapter->id, 'number' => $progress->chapter->display_number] : null,
            'page_number' => $progress->page_number,
            'last_read_at' => $progress->last_read_at?->toISOString(),
        ]);
        return response()->json([
            'bookmarks' => $bookmarks->map(fn ($title) => [
                'id' => $title->id, 'slug' => $title->slug, 'name' => $title->name,
                'cover_url' => $title->cover_path ? asset('storage/' . $title->cover_path) : null,
                'status' => $title->status, 'latest_chapter' => $title->latest_chapter_number !== null ? \App\Models\MangaChapter::formatNumber($title->latest_chapter_number) : null,
            ]),
            'history' => $history,
        ]);
    }

    /**
     * Добавляет опубликованный тайтл в закладки, не создавая дубль pivot-записи.
     */
    public function addBookmark(Request $request, MangaTitle $title)
    {
        abort_unless($title->is_published, 404);
        $request->user()->bookmarks()->syncWithoutDetaching([$title->id]);
        return response()->json(['bookmarked' => true]);
    }

    /**
     * Удаляет связь закладки текущего пользователя с указанным тайтлом.
     */
    public function removeBookmark(Request $request, MangaTitle $title)
    {
        $request->user()->bookmarks()->detach($title->id);
        return response()->json(['bookmarked' => false]);
    }
}
