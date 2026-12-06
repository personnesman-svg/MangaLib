<?php

namespace App\Console\Commands;

use App\Models\ChapterPage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Находит старые файлы chapters/, на которые больше не ссылается chapter_pages.
 * Возрастной порог защищает файлы, которые ещё могут находиться в процессе загрузки.
 */
class CleanupOrphanedChapterPageFiles extends Command
{
    protected $signature = 'manga:cleanup-orphaned-pages
        {--older-than=24 : Минимальный возраст файла в часах}
        {--dry-run : Только показать orphan-файлы, ничего не удаляя}';

    protected $description = 'Удаляет старые файлы страниц глав без записи в chapter_pages';

    /**
     * Обходит только chapters/, проверяет возраст файла и наличие ссылки в chapter_pages.
     * --dry-run проходит те же проверки, но не удаляет файлы; ошибки одного файла считаются
     * отдельно, чтобы не прерывать очистку остальных и вернуть FAILURE оператору при проблемах.
     */
    public function handle(): int
    {
        $hours = filter_var($this->option('older-than'), FILTER_VALIDATE_INT);
        if ($hours === false || $hours < 1 || $hours > 8760) {
            $this->error('--older-than должен быть целым числом от 1 до 8760.');
            return self::INVALID;
        }

        $disk = Storage::disk('public');
        $cutoff = now()->subHours($hours)->timestamp;
        $dryRun = (bool) $this->option('dry-run');
        $removed = 0;
        $failed = 0;

        // Обложки лежат в другом каталоге и этой командой не затрагиваются.
        foreach ($disk->allFiles('chapters') as $path) {
            try {
                if ($disk->lastModified($path) >= $cutoff) {
                    continue;
                }

                // Ссылка в БД — источник истины: нельзя удалять файл, даже старый, если он ещё используется страницей.
                if (ChapterPage::query()->where('image_path', $path)->exists()) {
                    continue;
                }

                if ($dryRun) {
                    $this->line('[dry-run] ' . $path);
                    $removed++;
                    continue;
                }

                if ($disk->delete($path)) {
                    $this->line('Deleted: ' . $path);
                    $removed++;
                } else {
                    $this->warn('Could not delete: ' . $path);
                    $failed++;
                }
            } catch (Throwable $exception) {
                $this->warn('Could not inspect ' . $path . ': ' . $exception->getMessage());
                $failed++;
            }
        }

        $this->info(($dryRun ? 'Orphan files found: ' : 'Orphan files deleted: ') . $removed);
        if ($failed > 0) {
            $this->warn('Files requiring manual inspection: ' . $failed);
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
