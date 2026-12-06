<?php
/**
 * Назначение: Публичное API каталога: фильтрует и сортирует опубликованные тайтлы, а также возвращает карточку тайтла и его опубликованные главы.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MangaTitle;
use App\Models\MangaChapter;
use App\Support\AgeGate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

/** Контроллер публичного каталога и карточки тайтла. */
class MangaTitleController extends Controller
{
    /**
     * Проверяет параметры фильтров, выбирает только опубликованные тайтлы и возвращает каталог страницами по 24 записи.
     */
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'status' => ['sometimes', 'nullable', 'in:ongoing,completed,hiatus,cancelled'],
            'genre' => ['sometimes', 'nullable', 'string', 'max:100'],
            'type' => ['sometimes', 'nullable', 'in:manga,manhwa,manhua,comic,webtoon,novel'],
            'year' => ['sometimes', 'nullable', 'integer', 'min:1900', 'max:' . (now()->year + 10)],
            'sort' => ['sometimes', 'nullable', 'in:updated,popular,name'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        // Для 18+ тайтлов AgeGate скрывает metadata и защищённую обложку до подтверждения в текущей session.
        $query = MangaTitle::query()->where('is_published', true)->with('genres:id,name,slug')
            ->withMax(['chapters as latest_chapter_number' => fn ($q) => $q->where('is_published', true)], 'number');
        if (!empty($validated['search'])) {
            $term = addcslashes($validated['search'], '%_\\');
            $query->where(function ($builder) use ($term, $validated) {
                $builder->where('name', 'like', "%{$term}%")
                    ->orWhere('original_name', 'like', "%{$term}%");
                if (!empty($validated['search'])) $builder->orWhereJsonContains('alternative_names', $validated['search']);
            });
        }
        if (!empty($validated['status'])) $query->where('status', $validated['status']);
        if (!empty($validated['type'])) $query->where('content_type', $validated['type']);
        if (!empty($validated['year'])) $query->where('release_year', $validated['year']);
        if (!empty($validated['genre'])) $query->whereHas('genres', fn ($q) => $q->where('slug', $validated['genre'])->orWhere('name', $validated['genre']));
        // Публикация/обновление глав отдельно обновляет updated_at тайтла.
        match ($validated['sort'] ?? 'updated') {
            'popular' => $query->orderByDesc('view_count')->orderByDesc('updated_at'),
            'name' => $query->orderBy('name'),
            default => $query->orderByDesc('updated_at'),
        };
        // Текущий контракт каталога возвращает описание целиком и использует LIKE-поиск; главы в карточке загружаются списком. При росте каталога стоит отдельно рассмотреть укороченное описание и пагинацию глав.
        $titles = $query->paginate(24)->withQueryString();
        $titles->getCollection()->transform(fn (MangaTitle $title) => [
            // 18+ карточки остаются видимыми в каталоге, но текст и обложка скрыты до подтверждения.

            'id' => $title->id, 'slug' => $title->slug, 'name' => $title->name,
            'description' => ($title->age_rating !== '18+' || AgeGate::isConfirmed($request)) ? $title->description : null,
            'original_name' => $title->original_name,
            'alternative_names' => ($title->age_rating !== '18+' || AgeGate::isConfirmed($request)) ? ($title->alternative_names ?? []) : [],
            'author' => $title->author,
            'artist' => $title->artist,
            'release_year' => $title->release_year,
            'content_type' => $title->content_type,
            'age_rating' => $title->age_rating,
            'is_colored' => $title->is_colored,
            'cover_url' => ($title->age_rating !== '18+' || AgeGate::isConfirmed($request)) && $title->cover_path ? '/api/titles/' . $title->id . '/cover' : null,
            'status' => $title->status, 'genres' => $title->genres->pluck('name')->values(),
            'latest_chapter' => $title->latest_chapter_number !== null ? MangaChapter::formatNumber($title->latest_chapter_number) : null,
            'view_count' => $title->view_count,
            'updated_at' => $title->updated_at?->toISOString(),
        ]);
        return response()->json($titles);
    }

    /** Карточка тайтла остаётся read-only: счётчик просмотров записывается отдельным POST endpoint ниже. */

    /**
     * Записывает уникальный просмотр опубликованного тайтла.
     * Для пользователя окно дедупликации — 24 часа, для гостя — 6 часов.
     * IP используется только внутри HMAC-ключа кэша и не сохраняется в БД.
     */
    public function recordView(Request $request, MangaTitle $title)
    {
        abort_unless($title->is_published, 404);
        if ($response = AgeGate::responseFor($request, (string) $title->age_rating)) {
            return $response;
        }

        $user = $request->user();
        if ($user) {
            $key = "title-view:user:{$user->id}:{$title->id}";
            $ttl = now()->addDay();
        } else {
            $ipHash = hash_hmac('sha256', (string) $request->ip(), (string) config('app.key'));
            $key = "title-view:guest:{$ipHash}:{$title->id}";
            $ttl = now()->addHours(6);
        }

        $counted = Cache::add($key, 1, $ttl);
        if ($counted) {
            DB::table('manga_titles')->where('id', $title->id)->increment('view_count');
        }

        $viewCount = (int) DB::table('manga_titles')->where('id', $title->id)->value('view_count');

        return response()->json(['view_count' => $viewCount, 'counted' => $counted]);
    }

    /**
     * Возвращает опубликованный тайтл, его жанры и только опубликованные главы с числом страниц.
     * Счётчик просмотров не меняется здесь: он записывается отдельным POST endpoint.
     */
    public function show(Request $request, string $slug)
    {
        $title = MangaTitle::query()->where('slug', $slug)->where('is_published', true)
            ->with('genres:id,name,slug')
            ->with(['chapters' => fn ($query) => $query->where('is_published', true)->withCount('pages')->orderByDesc('number')])
            ->firstOrFail();
        if ($response = AgeGate::responseFor($request, (string) $title->age_rating)) {
            return $response;
        }
        return response()->json(['data' => [
            'id' => $title->id, 'slug' => $title->slug, 'name' => $title->name,
            'description' => $title->description,
            'original_name' => $title->original_name,
            'alternative_names' => $title->alternative_names ?? [],
            'author' => $title->author,
            'artist' => $title->artist,
            'release_year' => $title->release_year,
            'content_type' => $title->content_type,
            'age_rating' => $title->age_rating,
            'is_colored' => $title->is_colored,
            'cover_url' => $title->cover_path ? '/api/titles/' . $title->id . '/cover' : null,
            'status' => $title->status, 'genres' => $title->genres->pluck('name')->values(),
            'view_count' => $title->view_count,
            // display_number форматирует DECIMAL на backend; frontend использует это значение как строку и не пересчитывает номер сам.
            'latest_chapter' => $title->chapters->first()?->display_number,
            'updated_at' => $title->updated_at?->toISOString(),
            'chapters' => $title->chapters->map(fn ($chapter) => [
                'id' => $chapter->id, 'number' => $chapter->display_number, 'name' => $chapter->name,
                'published_at' => $chapter->published_at?->toISOString(), 'pages_count' => $chapter->pages_count,
            ])->values(),
        ]]);
    }
}
