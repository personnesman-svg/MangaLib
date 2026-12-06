<?php

namespace App\Services;

use App\Models\ChapterPage;
use App\Models\MangaChapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Общая реализация безопасного управления страницами главы.
 * Контроллеры отдельно проверяют роль и владение; сервис повторно ограничивает
 * каждую операцию конкретной главой и сохраняет непрерывную нумерацию.
 */
class ChapterPageManager
{
    public function __construct(private readonly ImageStorage $imageStorage)
    {
    }

    public function list(MangaChapter $chapter, string $scope = 'public'): Collection
    {
        return $chapter->pages()->orderBy('page_number')->orderBy('id')->get()->map(
            fn (ChapterPage $page) => $this->present($page, $scope)
        );
    }

    public function reorder(MangaChapter $chapter, array $order, bool $unpublish): Collection
    {
        return DB::transaction(function () use ($chapter, $order, $unpublish) {
            $lockedChapter = MangaChapter::query()->lockForUpdate()->findOrFail($chapter->id);
            $pages = $lockedChapter->pages()->orderBy('page_number')->orderBy('id')->lockForUpdate()->get();
            $requestedIds = collect($order)->pluck('id')->map(fn ($id) => (int) $id)->values();
            $currentIds = $pages->pluck('id')->map(fn ($id) => (int) $id)->sort()->values();
            $sortedRequestedIds = $requestedIds->sort()->values();

            if ($requestedIds->count() !== $pages->count()
                || $requestedIds->unique()->count() !== $requestedIds->count()
                || $sortedRequestedIds->all() !== $currentIds->all()) {
                throw ValidationException::withMessages([
                    'order' => ['Передан неполный или посторонний список страниц этой главы.'],
                ]);
            }

            $byId = $pages->keyBy('id');
            $temporaryOffset = ((int) $pages->max('page_number')) + $pages->count() + 1;

            // Сначала освобождаем старые уникальные номера, затем присваиваем 1..N.
            foreach ($requestedIds as $index => $id) {
                $byId->get($id)->update(['page_number' => $temporaryOffset + $index]);
            }
            foreach ($requestedIds as $index => $id) {
                $byId->get($id)->update(['page_number' => $index + 1]);
            }

            $this->applyAuthorUnpublish($lockedChapter, $unpublish);
            $lockedChapter->title()->first()?->touch();

            return $lockedChapter->pages()->orderBy('page_number')->orderBy('id')->get();
        });
    }

    public function delete(MangaChapter $chapter, int $pageId, bool $unpublish): void
    {
        $path = DB::transaction(function () use ($chapter, $pageId, $unpublish) {
            $lockedChapter = MangaChapter::query()->lockForUpdate()->findOrFail($chapter->id);
            $page = $lockedChapter->pages()->lockForUpdate()->findOrFail($pageId);
            $path = $page->image_path;
            $page->delete();

            $remaining = $lockedChapter->pages()->orderBy('page_number')->orderBy('id')->lockForUpdate()->get();
            $temporaryOffset = ((int) $remaining->max('page_number')) + $remaining->count() + 1;
            foreach ($remaining as $index => $item) {
                $item->update(['page_number' => $temporaryOffset + $index]);
            }
            foreach ($remaining as $index => $item) {
                $item->update(['page_number' => $index + 1]);
            }

            $this->applyAuthorUnpublish($lockedChapter, $unpublish);
            $lockedChapter->title()->first()?->touch();

            return $path;
        });

        if (!Storage::disk('public')->delete($path)) {
            Log::warning('Chapter page file could not be deleted after database commit.', [
                'chapter_id' => $chapter->id,
                'page_id' => $pageId,
                'path' => $path,
            ]);
        }
    }

    public function replace(MangaChapter $chapter, int $pageId, UploadedFile $file, bool $unpublish): ChapterPage
    {
        $newPath = $this->imageStorage->store($file, "chapters/{$chapter->id}");
        if (!$newPath) {
            throw new \RuntimeException('Не удалось сохранить новое изображение страницы.');
        }

        try {
            [$oldPath, $updated] = DB::transaction(function () use ($chapter, $pageId, $newPath, $unpublish) {
                $lockedChapter = MangaChapter::query()->lockForUpdate()->findOrFail($chapter->id);
                $page = $lockedChapter->pages()->lockForUpdate()->findOrFail($pageId);
                $oldPath = $page->image_path;

                $page->update(['image_path' => $newPath]);
                $this->applyAuthorUnpublish($lockedChapter, $unpublish);
                $lockedChapter->title()->first()?->touch();

                return [$oldPath, $page->fresh()];
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($newPath);
            throw $exception;
        }

        if ($oldPath !== $newPath && !Storage::disk('public')->delete($oldPath)) {
            Log::warning('Replaced chapter page file could not be deleted after database commit.', [
                'chapter_id' => $chapter->id,
                'page_id' => $pageId,
                'path' => $oldPath,
            ]);
        }

        return $updated;
    }

    public function present(ChapterPage $page, string $scope = 'public'): array
    {
        $prefix = match ($scope) {
            'author' => '/api/author/pages/',
            'admin' => '/api/admin/pages/',
            default => '/api/pages/',
        };

        return [
            'id' => $page->id,
            'page_number' => (int) $page->page_number,
            'image_path' => $page->image_path,
            'url' => $prefix . $page->id . '/image',
        ];
    }

    private function applyAuthorUnpublish(MangaChapter $chapter, bool $unpublish): void
    {
        if ($unpublish && $chapter->is_published) {
            $chapter->update(['is_published' => false, 'published_at' => null]);
        }
    }
}
