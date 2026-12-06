<?php
/**
 * Назначение: Создаёт базовую таблицу тайтлов: URL, название, описание, обложка, статус и флаг публикации. Метод up() применяет изменение; down() пытается его отменить.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Анонимная миграция, которую Laravel запускает по имени файла и записывает в таблицу migrations. */
return new class extends Migration {
    /**
     * Создаёт основную запись каталога. Уникальный slug используется в публичном URL, is_published по умолчанию false закрывает черновики от публичной выдачи. Для поиска добавляется FULLTEXT-индекс на MySQL/MariaDB; SQLite-тесты используют LIKE.
     */
    public function up(): void
    {
        Schema::create('manga_titles', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('cover_path')->nullable();
            $table->enum('status', ['ongoing', 'completed', 'hiatus', 'cancelled'])->default('ongoing');
            $table->boolean('is_published')->default(false)->index();
            $table->timestamps();
            $table->index(['is_published', 'updated_at']);
        });

        // MySQL/MariaDB use FULLTEXT for production search; SQLite test runs use LIKE queries.
        if (Schema::getConnection()->getDriverName() !== 'sqlite') {
            Schema::table('manga_titles', function (Blueprint $table) {
                $table->fullText(['name', 'description']);
            });
        }
    }

    /**
     * Откатывает изменение схемы. Удаление столбцов/таблиц приводит к потере данных, хранившихся только в них.
     */
    public function down(): void { Schema::dropIfExists('manga_titles'); }
};
