<?php
/**
 * Назначение: пример отдельного Unit-теста для изолированной логики.
 * Пока здесь только smoke assertion; бизнес-тесты MangaLib будут добавляться по ID аудита.
 */

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ExampleTest extends TestCase
{
    public function test_true_is_true(): void
    {
        $this->assertTrue(true);
    }
}
