<?php
/**
 * Назначение: Дополнительные Artisan-команды, объявленные через routes/console.php.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Периодическая очистка orphan-файлов запускается только после 24 часов с момента записи.
Schedule::command('manga:cleanup-orphaned-pages --older-than=24')
    ->dailyAt('03:20')
    ->withoutOverlapping();

// Пример простой команды, зарегистрированной непосредственно в маршрутах Artisan.
Artisan::command('manga:about', function () {
    $this->info('Manga Platform API');
});
