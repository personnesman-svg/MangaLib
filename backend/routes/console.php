<?php
/**
 * Назначение: Дополнительные Artisan-команды, объявленные через routes/console.php.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// 24-часовое окно исключает файлы, которые могли появиться до commit DB transaction или ещё загружаться.
// withoutOverlapping предотвращает параллельный запуск двух очисток одного uploads volume.
Schedule::command('manga:cleanup-orphaned-pages --older-than=24')
    ->dailyAt('03:20')
    ->withoutOverlapping();

// Диагностическая команда без доступа к данным: проверяет, что Laravel загрузил console routes.
Artisan::command('manga:about', function () {
    $this->info('Manga Platform API');
});
