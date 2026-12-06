<?php
/**
 * Назначение: API кабинета автора: работает только с принадлежащими ему тайтлами, синхронизирует жанры и сохраняет обложки.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Genre;
use App\Models\MangaTitle;
use App\Services\ImageStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Контроллер операций автора над принадлежащими ему тайтлами. */
class AuthorTitleController extends Controller
{
    public function __construct(private readonly ImageStorage $imageStorage)
    {
    }

    /**
     * Возвращает только тайтлы, у которых owner_user_id совпадает с текущим пользователем.
     */
    public function index(Request $request)
    {
        $titles = MangaTitle::query()
            ->where('owner_user_id', $request->user()->id)
            ->with('genres:id,name,slug')
            ->withCount('chapters')
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (MangaTitle $title) => $this->titleData($title));

        return response()->json(['data' => $titles]);
    }

    /**
     * Создаёт новый черновик/заявку на модерацию, сохраняет жанры и при наличии загружает обложку.
     */
    public function store(Request $request)
    {
        $data = $this->validateTitle($request);
        $cover = $data['cover'] ?? null;
        unset($data['cover']);
        if ($request->boolean('clear_alternative_names')) $data['alternative_names'] = [];
        unset($data['clear_alternative_names']);
        $genreNames = $data['genres'] ?? [];
        unset($data['genres']);

        $data['slug'] = $this->uniqueSlug(($data['slug'] ?? '') ?: $data['name']);
        $data['owner_user_id'] = $request->user()->id;
        $data['is_published'] = false;
        $data['review_status'] = 'pending';
        $data['review_note'] = null;

        $storedCoverPath = null;
        try {
            return DB::transaction(function () use ($data, $genreNames, $cover, &$storedCoverPath) {
                $title = MangaTitle::create($data);
                $this->syncGenres($title, $genreNames);
                if ($cover) {
                    $storedCoverPath = $this->imageStorage->store($cover, "titles/{$title->id}", 1600, 2400);
                    $title->update(['cover_path' => $storedCoverPath]);
                }

                return response()->json(['data' => $this->titleData($title->fresh()->load('genres')->loadCount('chapters'))], 201);
            });
        } catch (\Throwable $exception) {
            if ($storedCoverPath !== null) Storage::disk('public')->delete($storedCoverPath);
            throw $exception;
        }
    }

    /**
     * Проверяет владение и сохраняет изменения тайтла; текущая логика возвращает любое редактирование на модерацию.
     */
    public function update(Request $request, MangaTitle $title)
    {
        $this->authorizeTitle($request, $title);
        $data = $this->validateTitle($request, $title->id);
        $cover = $data['cover'] ?? null;
        unset($data['cover']);
        if ($request->boolean('clear_alternative_names')) $data['alternative_names'] = [];
        unset($data['clear_alternative_names']);
        $genreNames = $data['genres'] ?? [];
        unset($data['genres']);

        if (array_key_exists('slug', $data) && $data['slug']) {
            // Изменение slug меняет публичный URL; отдельная история redirect здесь пока не ведётся, поэтому при правке slug учитывайте внешние ссылки.
            $normalizedSlug = Str::slug($data['slug']);
            abort_if(
                $normalizedSlug === '' || MangaTitle::where('slug', $normalizedSlug)->where('id', '<>', $title->id)->exists(),
                422,
                'Этот URL уже занят или не содержит допустимых символов.'
            );
            $data['slug'] = $normalizedSlug;
        } else {
            unset($data['slug']);
        }

        // Даже metadata-only правка снимает авторский тайтл с публикации: публичная версия возвращается только после повторного одобрения администратором.
        // Every author edit returns the item to moderation. An already published item is hidden until the admin re-approves it.
        $data['is_published'] = false;
        $data['review_status'] = 'pending';
        $data['review_note'] = null;
        $data['reviewed_by'] = null;
        $data['reviewed_at'] = null;

        $oldCoverPath = $title->cover_path;
        $newCoverPath = null;
        try {
            DB::transaction(function () use ($title, $data, $genreNames, $cover, &$newCoverPath) {
                $title->update($data);
                $this->syncGenres($title, $genreNames);
                if ($cover) {
                    $newCoverPath = $this->imageStorage->store($cover, "titles/{$title->id}", 1600, 2400);
                    $title->update(['cover_path' => $newCoverPath]);
                }
            });
        } catch (\Throwable $exception) {
            if ($newCoverPath !== null) Storage::disk('public')->delete($newCoverPath);
            throw $exception;
        }

        // Remove the previous cover only after the new database reference has committed.
        if ($newCoverPath !== null && $oldCoverPath !== null && $oldCoverPath !== $newCoverPath) {
            Storage::disk('public')->delete($oldCoverPath);
        }

        return response()->json(['data' => $this->titleData($title->fresh()->load('genres')->loadCount('chapters'))]);
    }

    /**
     * Разрешает удалять только собственные тайтлы, которые ещё ни разу не публиковались.
     */
    public function destroy(Request $request, MangaTitle $title)
    {
        $this->authorizeTitle($request, $title);
        abort_if($title->first_published_at !== null, 403, 'Тайтл, который уже публиковался, может удалить только администратор.');
        $chapterIds = $title->chapters()->pluck('id')->all();
        DB::transaction(fn () => $title->delete());

        // Preserve the files if the database delete rolls back.
        Storage::disk('public')->deleteDirectory("titles/{$title->id}");
        foreach ($chapterIds as $chapterId) Storage::disk('public')->deleteDirectory("chapters/{$chapterId}");
        return response()->noContent();
    }

    /**
     * Возвращает 404 для чужого тайтла, чтобы не раскрывать его существование автору.
     */
    private function authorizeTitle(Request $request, MangaTitle $title): void
    {
        abort_unless((int) $title->owner_user_id === (int) $request->user()->id, 404, 'Тайтл не найден.');
    }

    /**
     * Проверяет поля формы автора и ограничения для метаданных, жанров и изображения обложки.
     */
    // Похожие правила существуют в AdminTitleController; при дальнейшем рефакторинге не потеряйте разницу между авторским ownership и административным доступом.
    private function validateTitle(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'slug' => ['nullable', 'string', 'max:190', Rule::unique('manga_titles', 'slug')->ignore($id)],
            'original_name' => ['nullable', 'string', 'max:190'],
            'alternative_names' => ['sometimes', 'array', 'max:30'],
            'clear_alternative_names' => ['sometimes', 'boolean'],
            'alternative_names.*' => ['string', 'max:190'],
            'description' => ['nullable', 'string', 'max:30000'],
            'author' => ['nullable', 'string', 'max:190'],
            'artist' => ['nullable', 'string', 'max:190'],
            'release_year' => ['nullable', 'integer', 'min:1900', 'max:' . (now()->year + 10)],
            'content_type' => ['required', Rule::in(['manga', 'manhwa', 'manhua', 'comic', 'webtoon', 'novel'])],
            'age_rating' => ['required', Rule::in(['all', '12+', '16+', '18+'])],
            'is_colored' => ['sometimes', 'boolean'],
            'status' => ['required', Rule::in(['ongoing', 'completed', 'hiatus', 'cancelled'])],
            'genres' => ['sometimes', 'array', 'max:30'],
            'genres.*' => ['string', 'max:80'],
            'cover' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);
    }

    /**
     * Создаёт недостающие жанры и связывает выбранные жанры с текущим тайтлом.
     */
    // Автор может добавить новый жанр в общий справочник через firstOrCreate; отдельной модерации/whitelist жанров в этой версии нет.
    private function syncGenres(MangaTitle $title, array $names): void
    {
        $ids = [];
        foreach (array_unique(array_filter(array_map(fn ($name) => trim((string) $name), $names))) as $name) {
            $slug = Str::slug($name);
            if ($slug === '') continue;
            $genre = Genre::firstOrCreate(['slug' => $slug], ['name' => $name]);
            $ids[] = $genre->id;
        }
        $title->genres()->sync($ids);
    }

    /**
     * Подбирает свободный slug для нового тайтла; финальная уникальность дополнительно ограничивается индексом БД.
     */
    // Предварительная проверка slug не закрывает конкурентную гонку: окончательно уникальность обеспечивает индекс БД.
    private function uniqueSlug(string $value): string
    {
        $base = Str::slug($value);
        if ($base === '') $base = 'title';
        $slug = $base;
        $counter = 2;
        while (MangaTitle::where('slug', $slug)->exists()) $slug = $base . '-' . $counter++;
        return $slug;
    }

    /**
     * Формирует поля тайтла для кабинета автора, добавляя количество глав и URL обложки.
     */
    private function titleData(MangaTitle $title): array
    {
        return [
            'id' => $title->id,
            'slug' => $title->slug,
            'name' => $title->name,
            'original_name' => $title->original_name,
            'alternative_names' => $title->alternative_names ?? [],
            'description' => $title->description,
            'author' => $title->author,
            'artist' => $title->artist,
            'release_year' => $title->release_year,
            'content_type' => $title->content_type,
            'age_rating' => $title->age_rating,
            'is_colored' => $title->is_colored,
            'cover_url' => $title->cover_path ? '/api/author/titles/' . $title->id . '/cover' : null,
            'status' => $title->status,
            'is_published' => $title->is_published,
            'review_status' => $title->review_status,
            'review_note' => $title->review_note,
            'genres' => $title->genres?->pluck('name')->values() ?? [],
            'chapters_count' => $title->chapters_count ?? $title->chapters()->count(),
            'updated_at' => $title->updated_at?->toISOString(),
        ];
    }
}
