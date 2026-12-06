<?php
/**
 * Назначение: API администратора для списка глав, создания главы, изменения её публикации, загрузки страниц и удаления главы. Файлы сохраняются на диске public.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChapterPage;
use App\Models\MangaChapter;
use App\Models\MangaTitle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Контроллер управления главами от имени администратора. */
class AdminChapterController extends Controller
{
    /**
     * Возвращает главы указанного тайтла с количеством страниц; авторизация маршрута выполняется middleware admin.
     */
    public function index(MangaTitle $title)
    {
        $chapters = $title->chapters()->withCount('pages')->orderByDesc('number')->get()->map(fn (MangaChapter $chapter) => [
            'id' => $chapter->id,
            'number' => $chapter->number,
            'name' => $chapter->name,
            'is_published' => $chapter->is_published,
            'published_at' => $chapter->published_at?->toISOString(),
            'pages_count' => $chapter->pages_count,
        ]);
        return response()->json(['data' => $chapters]);
    }

    /**
     * Проверяет параметры новой главы и загруженные изображения, создаёт главу и записи страниц внутри транзакции. Файлы сохраняются на public-диск.
     */
    public function store(Request $request, MangaTitle $title)
    {
        $data = $request->validate([
            'number' => ['required', 'numeric', 'min:0', 'max:9999999.999'],
            'name' => ['nullable', 'string', 'max:190'],
            'is_published' => ['sometimes', 'boolean'],
            'pages' => ['sometimes', 'array', 'max:30'],
            'pages.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);
        // AUDIT: BE-05 — проверка номера до INSERT не защищает от параллельной гонки; UNIQUE-индекс остаётся последней защитой.
        abort_if(MangaChapter::where('manga_title_id', $title->id)->where('number', $data['number'])->exists(), 422, 'Глава с таким номером уже существует.');
        $files = $data['pages'] ?? [];
        $published = $request->boolean('is_published') && count($files) > 0;
        // AUDIT: BE-06 — файлы сохраняются в файловое хранилище внутри DB-транзакции; откат БД не удалит файл автоматически.
        $chapter = DB::transaction(function () use ($title, $data, $files, $published) {
            $chapter = $title->chapters()->create([
                'number' => $data['number'], 'name' => $data['name'] ?? null,
                'is_published' => false, 'published_at' => null,
            ]);
            foreach (array_values($files) as $index => $file) {
                $path = $file->store("chapters/{$chapter->id}", 'public');
                $chapter->pages()->create(['page_number' => $index + 1, 'image_path' => $path]);
            }
            if ($published) $chapter->update(['is_published' => true, 'published_at' => now()]);
            return $chapter;
        });
        return response()->json(['data' => $chapter->loadCount('pages')], 201);
    }

    /**
     * Изменяет номер, название или публикацию главы; при публикации требует хотя бы одну страницу и фиксирует published_at.
     */
    public function update(Request $request, MangaChapter $chapter)
    {
        $data = $request->validate([
            'number' => ['sometimes', 'numeric', 'min:0', 'max:9999999.999'],
            'name' => ['nullable', 'string', 'max:190'],
            'is_published' => ['sometimes', 'boolean'],
        ]);
        if (array_key_exists('number', $data)) {
            abort_if(MangaChapter::where('manga_title_id', $chapter->manga_title_id)->where('number', $data['number'])->where('id', '<>', $chapter->id)->exists(), 422, 'Глава с таким номером уже существует.');
        }
        if (($data['is_published'] ?? false) && !$chapter->pages()->exists()) abort(422, 'Нельзя публиковать главу без страниц.');
        if (($data['is_published'] ?? false) && !$chapter->is_published) $data['published_at'] = now();
        if (array_key_exists('is_published', $data) && !$data['is_published']) $data['published_at'] = null;
        $chapter->update($data);
        return response()->json(['data' => $chapter->fresh()->loadCount('pages')]);
    }

    /**
     * Добавляет новые страницы в конец главы, вычисляя следующий номер по максимальному page_number.
     */
    public function uploadPages(Request $request, MangaChapter $chapter)
    {
        $data = $request->validate([
            'pages' => ['required', 'array', 'min:1', 'max:30'],
            // AUDIT: BE-10 — проверяется тип и размер файла, но нет ограничения пиксельных размеров и удаления EXIF/GPS.
            'pages.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);
        // AUDIT: BE-05 — следующий page_number рассчитывается до блокировки главы; два параллельных аплоада могут выбрать одинаковый номер.
        $next = ((int) $chapter->pages()->max('page_number')) + 1;
        DB::transaction(function () use ($data, $chapter, &$next) {
            foreach ($data['pages'] as $file) {
                $path = $file->store("chapters/{$chapter->id}", 'public');
                $chapter->pages()->create(['page_number' => $next++, 'image_path' => $path]);
            }
        });
        return response()->json(['data' => $chapter->fresh()->loadCount('pages')]);
    }

    /**
     * Удаляет каталог изображений главы, затем удаляет запись главы; ответ не содержит тела (204).
     */
    public function destroy(MangaChapter $chapter)
    {
        // AUDIT: BE-06 — каталог файлов удаляется до подтверждения удаления записи главы в БД.
        Storage::disk('public')->deleteDirectory("chapters/{$chapter->id}");
        $chapter->delete();
        return response()->noContent();
    }
}
