<?php
/**
 * Назначение: Публичное чтение комментариев к опубликованному тайтлу и создание комментариев/ответов для вошедшего пользователя.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\MangaTitle;
use Illuminate\Http\Request;

/** Контроллер чтения и создания комментариев. */
class CommentController extends Controller
{
    /**
     * Показывает видимые корневые комментарии и ответы к опубликованному тайтлу; возвращает до 30 корневых записей на страницу.
     */
    public function index(MangaTitle $title)
    {
        abort_unless($title->is_published, 404);
        // AUDIT: BE-01 — фильтр is_visible применяется при чтении, но в API нет действий модерации/скрытия/удаления/жалобы.
        return response()->json(['data' => $title->comments()->whereNull('parent_id')->where('is_visible', true)
            ->with(['user:id,name', 'replies' => fn ($q) => $q->where('is_visible', true)->with('user:id,name')->latest()])
            ->latest()->paginate(30)]);
    }

    /**
     * Создаёт комментарий или ответ от имени текущего пользователя после проверки тайтла и родительского комментария.
     */
    public function store(Request $request, MangaTitle $title)
    {
        abort_unless($title->is_published, 404);
        $data = $request->validate([
            'content' => ['required', 'string', 'min:1', 'max:3000'],
            'parent_id' => ['nullable', 'integer', 'exists:comments,id'],
        ]);
        if (!empty($data['parent_id'])) {
            $parent = Comment::whereKey($data['parent_id'])->where('manga_title_id', $title->id)->whereNull('parent_id')->where('is_visible', true)->firstOrFail();
        }
        // AUDIT: BE-01 — комментарий сразу становится видимым; отдельной очереди проверки нет.
        $comment = $title->comments()->create([
            'user_id' => $request->user()->id,
            'parent_id' => $data['parent_id'] ?? null,
            'content' => trim($data['content']),
            'is_visible' => true,
        ]);
        return response()->json(['data' => $comment->load('user:id,name')], 201);
    }
}
