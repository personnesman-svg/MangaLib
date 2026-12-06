<?php
/**
 * Назначение: Добавляет счётчик просмотров тайтла с начальным значением 0 и индексом для сортировки. Метод up() применяет изменение; down() пытается его отменить.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Анонимная миграция, которую Laravel запускает по имени файла и записывает в таблицу migrations. */
return new class extends Migration {
    /**
     * Добавляет unsigned счётчик просмотров, default 0 для существующих тайтлов и индекс для сортировки каталога по популярности.
     */
    public function up(): void { Schema::table('manga_titles', fn (Blueprint $table) => $table->unsignedBigInteger('view_count')->default(0)->index()); }
    /**
     * Откатывает изменение схемы. Удаление столбцов/таблиц приводит к потере данных, хранившихся только в них.
     */
    public function down(): void { Schema::table('manga_titles', fn (Blueprint $table) => $table->dropColumn('view_count')); }
};
