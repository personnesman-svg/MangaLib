<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\MangaTitle;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function index(MangaTitle $title)
    {
        abort_unless($title->is_published, 404);

        return response()->json(['data' => $title->comments()
            ->whereNull('parent_id')
            ->where('is_visible', true)
            ->with([
                'user:id,name',
                'replies' => fn ($query) => $query->where('is_visible', true)->with('user:id,name')->latest(),
            ])
            ->latest()
            ->paginate(30)]);
    }

    public function store(Request $request, MangaTitle $title)
    {
        abort_unless($title->is_published, 404);
        $data = $request->validate([
            'content' => ['required', 'string', 'min:1', 'max:3000'],
            'parent_id' => ['nullable', 'integer', 'exists:comments,id'],
        ]);

        if (!empty($data['parent_id'])) {
            Comment::query()
                ->whereKey($data['parent_id'])
                ->where('manga_title_id', $title->id)
                ->whereNull('parent_id')
                ->where('is_visible', true)
                ->firstOrFail();
        }

        $comment = $title->comments()->create([
            'user_id' => $request->user()->id,
            'parent_id' => $data['parent_id'] ?? null,
            'content' => trim($data['content']),
            'is_visible' => true,
        ]);

        return response()->json(['data' => $comment->load('user:id,name')], 201);
    }

    public function update(Request $request, Comment $comment)
    {
        $this->authorizeOwner($request, $comment);
        $data = $request->validate([
            'content' => ['required', 'string', 'min:1', 'max:3000'],
        ]);

        $content = trim($data['content']);
        $comment->update([
            'content' => $content,
            'edited_at' => $content !== $comment->content ? now() : $comment->edited_at,
        ]);

        return response()->json(['data' => $comment->fresh()->load('user:id,name')]);
    }

    public function destroy(Request $request, Comment $comment)
    {
        $this->authorizeOwner($request, $comment);
        $comment->delete();

        return response()->noContent();
    }

    private function authorizeOwner(Request $request, Comment $comment): void
    {
        abort_unless((int) $comment->user_id === (int) $request->user()->id, 403, 'Вы можете изменять только собственные комментарии и ответы.');
    }
}
