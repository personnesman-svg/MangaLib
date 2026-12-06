<?php
/**
 * MangaLib: Базовый класс Feature/Unit тестов, поднимающий Laravel application.
 * Основа взята из официального skeleton Laravel 12.
 */

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Общая точка входа для PHPUnit: Laravel поднимает приложение из bootstrap/app.php,
 * подключает тестовое окружение и предоставляет HTTP/database testing helpers.
 * Специфичные настройки тестовой БД или fake services добавляйте в отдельные тестовые классы.
 */
abstract class TestCase extends BaseTestCase
{
    // Общая конфигурация пока не переопределяется: каждый тест задаёт только нужные ему fake/fixtures.
}
