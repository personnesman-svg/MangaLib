<?php
/**
 * Назначение: API кабинета автора: показывает главы его тайтла, создаёт главы, добавляет страницы и удаляет неопубликованные главы.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MangaChapter;
use App\Models\MangaTitle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Контроллер операций автора над главами его собственных тайтлов. */
class AuthorChapterController extends Controller
{
    /**
     * Сначала проверяет владение тайтлом, затем отдаёт список его глав и количество страниц.
     */
    public function index(Request $request, MangaTitle $title)
    {
        $this->authorizeTitle($request, $title);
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
     * Проверяет владение тайтлом, валидирует главу и изображения и создаёт черновик с файлами в транзакции.
     */
    public function store(Request $request, MangaTitle $title)
    {
        $this->authorizeTitle($request, $title);
        $data = $request->validate([
            'number' => ['required', 'numeric', 'min:0', 'max:9999999.999'],
            'name' => ['nullable', 'string', 'max:190'],
            'pages' => ['sometimes', 'array', 'max:30'],
            'pages.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);
        // AUDIT: BE-05 — проверка номера главы отделена от INSERT и не закрывает параллельную гонку.
        abort_if(MangaChapter::where('manga_title_id', $title->id)->where('number', $data['number'])->exists(), 422, 'Глава с таким номером уже существует.');
        $files = $data['pages'] ?? [];

        // AUDIT: BE-06 — загруженные файлы и записи БД создаются в одной DB-транзакции, но файловые операции не откатываются вместе с БД.
        $chapter = DB::transaction(function () use ($title, $data, $files) {
            $chapter = $title->chapters()->create([
                'number' => $data['number'], 'name' => $data['name'] ?? null,
                'is_published' => false, 'published_at' => null,
            ]);
            foreach (array_values($files) as $index => $file) {
                $path = $file->store("chapters/{$chapter->id}", 'public');
                $chapter->pages()->create(['page_number' => $index + 1, 'image_path' => $path]);
            }
            return $chapter;
        });

        return response()->json(['data' => $chapter->loadCount('pages')], 201);
    }

    /**
     * Проверяет владельца главы, добавляет страницы с возрастающими номерами и снимает опубликованную главу с публикации.
     */
    // AUDIT: BE-12 — автор может добавлять страницы пачкой, но отдельные страницы нельзя заменить, удалить или переместить.
    public function uploadPages(Request $request, MangaChapter $chapter)
    {
        $this->authorizeChapter($request, $chapter);
        $data = $request->validate([
            'pages' => ['required', 'array', 'min:1', 'max:30'],
            // AUDIT: BE-10 — проверяется тип и размер файла, но нет ограничения пиксельных размеров и удаления EXIF/GPS.
            'pages.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,avif', 'max:15360'],
        ]);

        // AUDIT: BE-05 — max(page_number) читается до транзакционной записи и без блокировки строки главы.
        $next = ((int) $chapter->pages()->max('page_number')) + 1;
        DB::transaction(function () use ($data, $chapter, &$next) {
            foreach ($data['pages'] as $file) {
                $path = $file->store("chapters/{$chapter->id}", 'public');
                $chapter->pages()->create(['page_number' => $next++, 'image_path' => $path]);
            }
            // AUDIT: BE-04 — добавление страниц снимает опубликованную главу с публикации до повторной проверки администратором.
            if ($chapter->is_published) $chapter->update(['is_published' => false, 'published_at' => null]);
        });

        return response()->json(['data' => $chapter->fresh()->loadCount('pages')]);
    }

    /**
     * Разрешает автору удалять только собственную неопубликованную главу и её каталог изображений.
     */
    public function destroy(Request $request, MangaChapter $chapter)
    {
        $this->authorizeChapter($request, $chapter);
        abort_if($chapter->is_published, 403, 'Опубликованную главу может удалить только администратор.');
        // AUDIT: BE-06 — файлы удаляются до удаления строки главы в базе данных.
        Storage::disk('public')->deleteDirectory("chapters/{$chapter->id}");
        $chapter->delete();
        return response()->noContent();
    }

    /**
     * Скрывает чужой тайтл ответом 404, сравнивая owner_user_id с id текущего пользователя.
     */
    private function authorizeTitle(Request $request, MangaTitle $title): void
    {
        abort_unless((int) $title->owner_user_id === (int) $request->user()->id, 404, 'Тайтл не найден.');
    }

    /**
     * Находит владельца через связь главы с тайтлом и скрывает чужую главу ответом 404.
     */
    private function authorizeChapter(Request $request, MangaChapter $chapter): void
    {
        abort_unless((int) $chapter->title()->value('owner_user_id') === (int) $request->user()->id, 404, 'Глава не найдена.');
    }
}
