<?php
/**
 * Административное управление главами и страницами: очередь модерации, CRUD глав,
 * публикация, пакетная загрузка, reorder, замена и удаление изображений.
 * Роль admin обеспечивается маршрутом; файловые операции делегируются ImageStorage
 * и ChapterPageManager, а транзакции защищают номера и связи в MySQL.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MangaChapter;
use App\Models\MangaTitle;
use App\Services\ChapterPageManager;
use App\Services\ImageStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** API админки для глав; администратор может менять опубликованный контент. */
class AdminChapterController extends Controller
{
    public function __construct(
        private readonly ChapterPageManager $pageManager,
        private readonly ImageStorage $imageStorage,
    )
    {
    }

    /**
     * Возвращает общую очередь глав авторов: только неопубликованные главы с загруженными страницами.
     * Пагинация и поиск выполняются в базе, а не на клиенте.
     */
    public function moderationQueue(Request $request)
    {
        $query = MangaChapter::query()
            ->where('is_published', false)
            ->whereHas('pages')
            ->whereHas('title', fn ($title) => $title->whereNotNull('owner_user_id'))
            ->with(['title:id,slug,name,owner_user_id', 'title.owner:id,name,email'])
            ->withCount('pages')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $search = $request->string('search')->trim()->toString();
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\\\') . '%';
            $query->where(function ($builder) use ($like) {
                $builder->where('name', 'like', $like)
                    ->orWhere('number', 'like', $like)
                    ->orWhereHas('title', function ($title) use ($like) {
                        $title->where('name', 'like', $like)
                            ->orWhereHas('owner', fn ($owner) => $owner
                                ->where('name', 'like', $like)
                                ->orWhere('email', 'like', $like));
                    });
            });
        }

        $chapters = $query->paginate(30)->through(fn (MangaChapter $chapter) => [
            'id' => $chapter->id,
            'number' => $chapter->display_number,
            'name' => $chapter->name,
            'created_at' => $chapter->created_at?->toISOString(),
            'updated_at' => $chapter->updated_at?->toISOString(),
            'pages_count' => $chapter->pages_count,
            'title' => [
                'id' => $chapter->title->id,
                'slug' => $chapter->title->slug,
                'name' => $chapter->title->name,
                'owner_user_id' => $chapter->title->owner_user_id,
            ],
            'owner' => $chapter->title->owner ? [
                'id' => $chapter->title->owner->id,
                'name' => $chapter->title->owner->name,
                'email' => $chapter->title->owner->email,
            ] : null,
        ]);

        return response()->json($chapters);
    }

    /** Возвращает главы тайтла и количество страниц для административного списка. */
    public function index(MangaTitle $title)
    {
        $chapters = $title->chapters()->withCount('pages')->orderByDesc('number')->get()->map(fn (MangaChapter $chapter) => [
            'id' => $chapter->id,
            'number' => $chapter->display_number,
            'name' => $chapter->name,
            'is_published' => $chapter->is_published,
            'published_at' => $chapter->published_at?->toISOString(),
            'pages_count' => $chapter->pages_count,
        ]);

        return response()->json(['data' => $chapters]);
    }

    /** Создаёт главу и сохраняет выбранную партию страниц; публикация возможна только при наличии страницы. */
    public function store(Request $request, MangaTitle $title)
    {
        $data = $request->validate([
            'number' => ['required', 'numeric', 'min:0', 'max:9999999.999'],
            'name' => ['nullable', 'string', 'max:190'],
            'is_published' => ['sometimes', 'boolean'],
            'pages' => ['sometimes', 'array', 'max:30'],
            'pages.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);

        $files = array_values($data['pages'] ?? []);
        $storedPaths = [];
        $published = $request->boolean('is_published') && count($files) > 0;

        try {
            $chapter = DB::transaction(function () use ($title, $data, $files, $published, &$storedPaths) {
                $lockedTitle = MangaTitle::query()->lockForUpdate()->findOrFail($title->id);
                abort_if(
                    MangaChapter::where('manga_title_id', $lockedTitle->id)->where('number', $data['number'])->exists(),
                    422,
                    'Глава с таким номером уже существует.'
                );

                $chapter = $lockedTitle->chapters()->create([
                    'number' => $data['number'],
                    'name' => $data['name'] ?? null,
                    'is_published' => false,
                    'published_at' => null,
                ]);

                foreach ($files as $index => $file) {
                    $path = $this->imageStorage->store($file, "chapters/{$chapter->id}");
                    if (!$path) {
                        throw new \RuntimeException('Не удалось сохранить страницу главы.');
                    }
                    $storedPaths[] = $path;
                    $chapter->pages()->create(['page_number' => $index + 1, 'image_path' => $path]);
                }

                if ($published) {
                    $chapter->update(['is_published' => true, 'published_at' => now()]);
                    $lockedTitle->touch();
                }

                return $chapter;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        return response()->json(['data' => $chapter->loadCount('pages')], 201);
    }

    /** Обновляет номер/название/публикацию; блокировка главы и проверка уникальности защищают конкурентные изменения. */
    public function update(Request $request, MangaChapter $chapter)
    {
        $data = $request->validate([
            'number' => ['sometimes', 'numeric', 'min:0', 'max:9999999.999'],
            'name' => ['nullable', 'string', 'max:190'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($chapter, $data) {
            $lockedChapter = MangaChapter::query()->lockForUpdate()->findOrFail($chapter->id);
            if (array_key_exists('number', $data)) {
                abort_if(
                    MangaChapter::where('manga_title_id', $lockedChapter->manga_title_id)
                        ->where('number', $data['number'])
                        ->where('id', '<>', $lockedChapter->id)
                        ->exists(),
                    422,
                    'Глава с таким номером уже существует.'
                );
            }
            if (($data['is_published'] ?? false) && !$lockedChapter->pages()->exists()) {
                abort(422, 'Нельзя публиковать главу без страниц.');
            }
            if (($data['is_published'] ?? false) && !$lockedChapter->is_published) {
                $data['published_at'] = now();
            }
            if (array_key_exists('is_published', $data) && !$data['is_published']) {
                $data['published_at'] = null;
            }

            $lockedChapter->update($data);
            if ($data !== []) {
                $lockedChapter->title()->first()?->touch();
            }
        });

        return response()->json(['data' => $chapter->fresh()->loadCount('pages')]);
    }

    /** Добавляет страницы в конец текущего порядка; row lock сериализует вычисление следующего page_number. */
    public function uploadPages(Request $request, MangaChapter $chapter)
    {
        $data = $request->validate([
            'pages' => ['required', 'array', 'min:1', 'max:30'],
            'pages.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);

        $storedPaths = [];
        try {
            DB::transaction(function () use ($data, $chapter, &$storedPaths) {
                $lockedChapter = MangaChapter::query()->lockForUpdate()->findOrFail($chapter->id);
                $next = ((int) $lockedChapter->pages()->max('page_number')) + 1;

                foreach (array_values($data['pages']) as $index => $file) {
                    $path = $this->imageStorage->store($file, "chapters/{$lockedChapter->id}");
                    if (!$path) {
                        throw new \RuntimeException('Не удалось сохранить страницу главы.');
                    }
                    $storedPaths[] = $path;
                    $lockedChapter->pages()->create([
                        'page_number' => $next + $index,
                        'image_path' => $path,
                    ]);
                }

                if ($lockedChapter->is_published) {
                    $lockedChapter->update(['is_published' => false, 'published_at' => null]);
                    $lockedChapter->title()->first()?->touch();
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        return response()->json(['data' => $chapter->fresh()->loadCount('pages')]);
    }

    /** Возвращает страницы с административными URL изображений. */
    public function pages(MangaChapter $chapter)
    {
        return response()->json(['data' => $this->pageManager->list($chapter, 'admin')]);
    }

    /** Принимает порядок страниц; сервис отвергает неполные/чужие ID и нормализует номера в транзакции. */
    public function reorderPages(Request $request, MangaChapter $chapter)
    {
        $data = $request->validate([
            'order' => ['required', 'array', 'min:1', 'max:1000'],
            'order.*.id' => ['required', 'integer', 'distinct'],
            'order.*.page_number' => ['sometimes', 'integer', 'min:1'],
        ]);

        $pages = $this->pageManager->reorder($chapter, $data['order'], false);
        Log::info('Administrator reordered chapter pages.', [
            'admin_user_id' => $request->user()->id,
            'chapter_id' => $chapter->id,
            'page_ids' => $pages->pluck('id')->all(),
        ]);

        return response()->json(['data' => $this->pageManager->list($chapter)]);
    }

    /** Удаляет одну страницу, перенумеровывает остаток; детали файлового cleanup выполняет сервис. */
    public function destroyPage(Request $request, MangaChapter $chapter, int $page)
    {
        $this->pageManager->delete($chapter, $page, false);
        Log::info('Administrator deleted a chapter page.', [
            'admin_user_id' => $request->user()->id,
            'chapter_id' => $chapter->id,
            'page_id' => $page,
        ]);

        return response()->noContent();
    }

    /** Заменяет файл страницы без изменения её позиции; администратор не снимает главу с публикации автоматически. */
    public function replacePage(Request $request, MangaChapter $chapter, int $page)
    {
        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);

        $updated = $this->pageManager->replace($chapter, $page, $data['image'], false);
        Log::info('Administrator replaced a chapter page.', [
            'admin_user_id' => $request->user()->id,
            'chapter_id' => $chapter->id,
            'page_id' => $page,
        ]);

        return response()->json(['data' => $this->pageManager->present($updated, 'admin')]);
    }

    /** Удаляет главу в БД, затем освобождает её каталог файлов после commit. */
    public function destroy(MangaChapter $chapter)
    {
        $paths = $chapter->pages()->pluck('image_path')->all();
        DB::transaction(function () use ($chapter) {
            $lockedChapter = MangaChapter::query()->lockForUpdate()->findOrFail($chapter->id);
            $lockedChapter->delete();
            $lockedChapter->title()->first()?->touch();
        });

        foreach ($paths as $path) {
            if (!Storage::disk('public')->delete($path)) {
                Log::warning('Chapter page file could not be deleted after chapter removal.', [
                    'chapter_id' => $chapter->id,
                    'path' => $path,
                ]);
            }
        }
        Storage::disk('public')->deleteDirectory("chapters/{$chapter->id}");

        return response()->noContent();
    }
}
