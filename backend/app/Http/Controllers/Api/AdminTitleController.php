<?php
/**
 * Назначение: API администратора для списка, создания, изменения, модерации и удаления тайтлов; управляет жанрами и файлами обложек.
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

/** Контроллер административного CRUD и модерации тайтлов. */
class AdminTitleController extends Controller
{
    public function __construct(private readonly ImageStorage $imageStorage)
    {
    }

    /**
     * Формирует административный список тайтлов, подключает жанры и владельцев, применяет поиск и серверную пагинацию.
     */
    public function index(Request $request)
    {
        $query = MangaTitle::query()->with(['genres:id,name,slug', 'owner:id,name,email'])->withCount('chapters')->orderByDesc('updated_at');
        if ($search = $request->string('search')->trim()->toString()) {
            $query->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%');
        }
        $titles = $query->paginate(30);
        $titles->getCollection()->transform(fn (MangaTitle $title) => [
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
            'cover_url' => $title->cover_path ? '/api/admin/titles/' . $title->id . '/cover' : null,
            'status' => $title->status,
            'is_published' => $title->is_published,
            'owner_user_id' => $title->owner_user_id,
            'owner_name' => $title->owner?->name,
            'owner_email' => $title->owner?->email,
            'review_status' => $title->review_status ?? 'draft',
            'review_note' => $title->review_note,
            'reviewed_at' => $title->reviewed_at?->toISOString(),
            'genres' => $title->genres->pluck('name')->values(),
            'chapters_count' => $title->chapters_count,
            'updated_at' => $title->updated_at?->toISOString(),
        ]);
        return response()->json($titles);
    }

    /**
     * Проверяет поля нового тайтла, подготавливает slug/жанры/статус публикации и создаёт запись вместе с обложкой.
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
        $data['is_published'] = $request->boolean('is_published');
        $data['is_colored'] = $request->boolean('is_colored');
        $data['review_status'] = $data['is_published'] ? 'approved' : 'draft';
        $data['review_note'] = null;
        $data['reviewed_by'] = $data['is_published'] ? $request->user()->id : null;
        $data['reviewed_at'] = $data['is_published'] ? now() : null;
        $data['first_published_at'] = $data['is_published'] ? now() : null;

        $storedCoverPath = null;
        try {
            return DB::transaction(function () use ($data, $genreNames, $cover, &$storedCoverPath) {
                $title = MangaTitle::create($data);
                $this->syncGenres($title, $genreNames);
                if ($cover) {
                    $storedCoverPath = $this->imageStorage->store($cover, "titles/{$title->id}", 1600, 2400);
                    $title->update(['cover_path' => $storedCoverPath]);
                }
                return response()->json(['data' => $title->load('genres')], 201);
            });
        } catch (\Throwable $exception) {
            if ($storedCoverPath !== null) Storage::disk('public')->delete($storedCoverPath);
            throw $exception;
        }
    }

    /**
     * Обновляет данные тайтла, связи жанров и при необходимости заменяет файл обложки.
     */
    public function update(Request $request, MangaTitle $title)
    {
        $data = $this->validateTitle($request, $title->id);
        $cover = $data['cover'] ?? null;
        unset($data['cover']);
        if ($request->boolean('clear_alternative_names')) $data['alternative_names'] = [];
        unset($data['clear_alternative_names']);
        $genreNames = $data['genres'] ?? [];
        unset($data['genres']);
        if (array_key_exists('slug', $data) && $data['slug']) {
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
        $data['is_published'] = $request->boolean('is_published');
        $data['is_colored'] = $request->boolean('is_colored');
        if ($data['is_published']) {
            $data['review_status'] = 'approved';
            $data['review_note'] = null;
            $data['reviewed_by'] = $request->user()->id;
            $data['reviewed_at'] = now();
            $data['first_published_at'] = $title->first_published_at ?? now();
        } elseif ($title->is_published) {
            $data['review_status'] = 'draft';
            $data['reviewed_by'] = null;
            $data['reviewed_at'] = null;
        }

        $oldCoverPath = $title->cover_path;
        $newCoverPath = null;
        try {
            DB::transaction(function () use ($title, $data, $genreNames, $cover, &$newCoverPath) {
                $title->update($data);
                if (is_array($genreNames)) $this->syncGenres($title, $genreNames);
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

        return response()->json(['data' => $title->fresh()->load('genres')]);
    }

    /**
     * Принимает решение модератора approved/rejected и сохраняет публикационный статус и комментарий.
     */
    public function review(Request $request, MangaTitle $title)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'review_note' => ['nullable', 'string', 'max:5000'],
        ]);

        $approved = $data['status'] === 'approved';
        abort_if($approved && !$title->cover_path, 422, 'Перед публикацией добавь обложку тайтла.');

        $title->update([
            'is_published' => $approved,
            'review_status' => $data['status'],
            'review_note' => $approved ? null : ($data['review_note'] ?? 'Требуются исправления.'),
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'first_published_at' => $approved ? ($title->first_published_at ?? now()) : $title->first_published_at,
        ]);

        return response()->json(['data' => [
            'id' => $title->id,
            'is_published' => $title->is_published,
            'review_status' => $title->review_status,
            'review_note' => $title->review_note,
        ]]);
    }

    /**
     * Удаляет каталоги обложки и глав, а затем сам тайтл; связанные строки удаляются также по внешним ключам.
     */
    public function destroy(MangaTitle $title)
    {
        $chapterIds = $title->chapters()->pluck('id')->all();
        DB::transaction(fn () => $title->delete());

        // The database cascade commits before the related files are removed.
        Storage::disk('public')->deleteDirectory("titles/{$title->id}");
        foreach ($chapterIds as $chapterId) Storage::disk('public')->deleteDirectory("chapters/{$chapterId}");
        return response()->noContent();
    }

    /**
     * Проверяет ввод тайтла. При редактировании текущий id исключается из проверки уникальности slug.
     */
    // Правила валидации полей близки к AuthorTitleController; при изменениях сохраняйте одинаковые ограничения данных, но не смешивайте admin и owner authorization.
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
            'is_published' => ['sometimes', 'boolean'],
            'genres' => ['sometimes', 'array', 'max:30'],
            'genres.*' => ['string', 'max:80'],
            'cover' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);
    }

    /**
     * Нормализует названия жанров, получает или создаёт соответствующие записи и синхронизирует pivot-таблицу тайтла.
     */
    private function syncGenres(MangaTitle $title, array $names): void
    {
        $ids = [];
        foreach (array_unique(array_filter(array_map(fn ($n) => trim((string) $n), $names))) as $name) {
            $slug = Str::slug($name);
            if ($slug === '') continue;
            $genre = Genre::firstOrCreate(['slug' => $slug], ['name' => $name]);
            $ids[] = $genre->id;
        }
        $title->genres()->sync($ids);
    }

    /**
     * Строит свободный URL-slug на основе названия, добавляя числовой суффикс при совпадении.
     */
    // Проверка slug упрощает обычный путь, но не закрывает параллельную гонку: уникальный индекс БД остаётся окончательной защитой от дублей.
    private function uniqueSlug(string $value): string
    {
        $base = Str::slug($value);
        if ($base === '') $base = 'title';
        $slug = $base;
        $counter = 2;
        while (MangaTitle::where('slug', $slug)->exists()) $slug = $base . '-' . $counter++;
        return $slug;
    }
}
