<?php
/**
 * Административная модерация комментариев: фильтрация/пагинация, правка текста,
 * скрытие/восстановление видимости и удаление. Доступ обеспечен admin middleware
 * в маршруте; каждое изменение дополнительно пишет audit-событие в Laravel log.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Изолированный от пользовательского API контроллер административных действий над любыми комментариями. */
class AdminCommentController extends Controller
{
    /** Фильтрует комментарии по тайтлу, автору и видимости; ограничивает per_page и включает данные для таблицы админки. */
    public function index(Request $request)
    {
        $data = $request->validate([
            'title_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'user_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'is_visible' => ['sometimes', 'nullable', 'in:0,1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $query = Comment::query()
            ->with(['user:id,name', 'title:id,name,slug'])
            ->latest();

        if (!empty($data['title_id'])) {
            $query->where('manga_title_id', $data['title_id']);
        }
        if (!empty($data['user_id'])) {
            $query->where('user_id', $data['user_id']);
        }
        if (array_key_exists('is_visible', $data) && $data['is_visible'] !== null && $data['is_visible'] !== '') {
            $query->where('is_visible', (bool) $data['is_visible']);
        }

        return response()->json($query->paginate(40)->withQueryString());
    }

    /** Меняет только переданные поля; content и is_visible могут обновляться отдельно или вместе. */
    public function update(Request $request, Comment $comment)
    {
        $data = $request->validate([
            'is_visible' => ['sometimes', 'boolean'],
            'content' => ['sometimes', 'string', 'min:1', 'max:3000'],
        ]);
        if (!$data) {
            abort(422, 'Не передано изменений комментария.');
        }
        if (array_key_exists('content', $data)) {
            $data['content'] = trim($data['content']);
            if ($data['content'] !== $comment->content) {
                $data['edited_at'] = now();
            }
        }

        $before = ['is_visible' => $comment->is_visible, 'content' => $comment->content];
        $comment->update($data);

        Log::info('Administrator moderated a comment.', [
            'admin_user_id' => $request->user()->id,
            'comment_id' => $comment->id,
            'before' => $before,
            'after' => ['is_visible' => $comment->is_visible, 'content' => $comment->content],
        ]);

        return response()->json(['data' => $comment->fresh()->load('user:id,name', 'title:id,name,slug')]);
    }

    /** Физически удаляет комментарий; каскадный FK может удалить его ответы. Событие фиксируется в Laravel log. */
    public function destroy(Request $request, Comment $comment)
    {
        Log::warning('Administrator deleted a comment.', [
            'admin_user_id' => $request->user()->id,
            'comment_id' => $comment->id,
            'title_id' => $comment->manga_title_id,
            'author_user_id' => $comment->user_id,
        ]);
        $comment->delete();

        return response()->noContent();
    }
}
