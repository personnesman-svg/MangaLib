<?php
/**
 * MangaLib: Список ServiceProvider, которые Laravel загружает при старте.
 * Основа взята из официального skeleton Laravel 12.
 */

use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
];
