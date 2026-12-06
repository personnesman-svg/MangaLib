<?php
/**
 * API глав и страниц в кабинете автора. Каждый метод проверяет владельца тайтла
 * через authorizeTitle/authorizeChapter даже при наличии role middleware.
 * Авторские изменения опубликованной главы снимают её с публикации; общие алгоритмы
 * нумерации и файлового жизненного цикла находятся в ChapterPageManager.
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

/** Контроллер ограниченных авторских операций над собственным контентом. */
class AuthorChapterController extends Controller
{
    public function __construct(
        private readonly ChapterPageManager $pageManager,
        private readonly ImageStorage $imageStorage,
    )
    {
    }

    /** Список глав доступен только владельцу указанного тайтла. */
    public function index(Request $request, MangaTitle $title)
    {
        $this->authorizeTitle($request, $title);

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

    /** Создаёт неопубликованную главу; сервер сохраняет порядок multipart-массива страниц. */
    public function store(Request $request, MangaTitle $title)
    {
        $this->authorizeTitle($request, $title);
        $data = $request->validate([
            'number' => ['required', 'numeric', 'min:0', 'max:9999999.999'],
            'name' => ['nullable', 'string', 'max:190'],
            'pages' => ['sometimes', 'array', 'max:30'],
            'pages.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);
        $files = array_values($data['pages'] ?? []);
        $storedPaths = [];

        try {
            $chapter = DB::transaction(function () use ($title, $data, $files, &$storedPaths) {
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

                return $chapter;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        return response()->json(['data' => $chapter->loadCount('pages')], 201);
    }

    /** Добавляет страницы после текущего последнего номера; изменение опубликованной главы снимает её с публикации. */
    public function uploadPages(Request $request, MangaChapter $chapter)
    {
        $this->authorizeChapter($request, $chapter);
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
                }
                $lockedChapter->title()->first()?->touch();
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);
            throw $exception;
        }

        return response()->json(['data' => $chapter->fresh()->loadCount('pages')]);
    }

    /** Список страниц с author-only URL; проверка владельца выполняется до выдачи данных. */
    public function pages(Request $request, MangaChapter $chapter)
    {
        $this->authorizeChapter($request, $chapter);

        return response()->json(['data' => $this->pageManager->list($chapter, 'author')]);
    }

    /** Переставляет полный набор страниц собственной главы; сервис снимает опубликованную главу с публикации. */
    public function reorderPages(Request $request, MangaChapter $chapter)
    {
        $this->authorizeChapter($request, $chapter);
        $data = $request->validate([
            'order' => ['required', 'array', 'min:1', 'max:1000'],
            'order.*.id' => ['required', 'integer', 'distinct'],
            'order.*.page_number' => ['sometimes', 'integer', 'min:1'],
        ]);

        $pages = $this->pageManager->reorder($chapter, $data['order'], true);
        Log::info('Author reordered own chapter pages; chapter was unpublished when necessary.', [
            'author_user_id' => $request->user()->id,
            'chapter_id' => $chapter->id,
            'page_ids' => $pages->pluck('id')->all(),
        ]);

        return response()->json(['data' => $this->pageManager->list($chapter)]);
    }

    /** Удаляет собственную страницу, уплотняет номера и при необходимости снимает главу с публикации. */
    public function destroyPage(Request $request, MangaChapter $chapter, int $page)
    {
        $this->authorizeChapter($request, $chapter);
        $this->pageManager->delete($chapter, $page, true);
        Log::info('Author deleted a page from own chapter.', [
            'author_user_id' => $request->user()->id,
            'chapter_id' => $chapter->id,
            'page_id' => $page,
        ]);

        return response()->noContent();
    }

    /** Заменяет файл страницы, сохраняя page_number и повторно отправляя главу на проверку. */
    public function replacePage(Request $request, MangaChapter $chapter, int $page)
    {
        $this->authorizeChapter($request, $chapter);
        $data = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);

        $updated = $this->pageManager->replace($chapter, $page, $data['image'], true);
        Log::info('Author replaced a page in own chapter.', [
            'author_user_id' => $request->user()->id,
            'chapter_id' => $chapter->id,
            'page_id' => $page,
        ]);

        return response()->json(['data' => $this->pageManager->present($updated, 'author')]);
    }

    /** Автор может удалить только неопубликованную главу; статус перепроверяется под блокировкой. */
    public function destroy(Request $request, MangaChapter $chapter)
    {
        $this->authorizeChapter($request, $chapter);
        abort_if($chapter->is_published, 403, 'Опубликованную главу может удалить только администратор.');

        $paths = $chapter->pages()->pluck('image_path')->all();
        DB::transaction(function () use ($chapter) {
            $lockedChapter = MangaChapter::query()->lockForUpdate()->findOrFail($chapter->id);
            abort_if($lockedChapter->is_published, 403, 'Опубликованную главу может удалить только администратор.');
            $lockedChapter->delete();
            $lockedChapter->title()->first()?->touch();
        });

        foreach ($paths as $path) {
            Storage::disk('public')->delete($path);
        }
        Storage::disk('public')->deleteDirectory("chapters/{$chapter->id}");

        return response()->noContent();
    }

    /** Возвращает 404 для чужого тайтла, не раскрывая автору сам факт его существования. */
    private function authorizeTitle(Request $request, MangaTitle $title): void
    {
        abort_unless((int) $title->owner_user_id === (int) $request->user()->id, 404, 'Тайтл не найден.');
    }

    /** Проверяет владельца через родительский тайтл; route binding сам по себе ownership не гарантирует. */
    private function authorizeChapter(Request $request, MangaChapter $chapter): void
    {
        abort_unless((int) $chapter->title()->value('owner_user_id') === (int) $request->user()->id, 404, 'Глава не найдена.');
    }
}
