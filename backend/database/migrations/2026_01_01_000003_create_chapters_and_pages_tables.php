<?php
/**
 * Назначение: Создаёт таблицы глав и страниц. Уникальные составные индексы не дают повторить номер главы в тайтле или номер страницы в главе. Метод up() применяет изменение; down() пытается его отменить.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Анонимная миграция, которую Laravel запускает по имени файла и записывает в таблицу migrations. */
return new class extends Migration {
    /**
     * Создаёт главы и дочерние страницы. Составные UNIQUE индексы обеспечивают уникальный номер главы в пределах тайтла и уникальный page_number в пределах главы; cascade удаляет дочерние строки вместе с родителем.
     */
    public function up(): void
    {
        Schema::create('manga_chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manga_title_id')->constrained()->cascadeOnDelete();
            $table->decimal('number', 10, 3);
            $table->string('name')->nullable();
            $table->boolean('is_published')->default(false)->index();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            // Номер главы уникален только внутри своего тайтла; блокировка в контроллере сериализует вычисление следующего номера.
            $table->unique(['manga_title_id', 'number']);
        });
        Schema::create('chapter_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manga_chapter_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('page_number');
            $table->string('image_path');
            $table->timestamps();
            // page_number не может повторяться в одной главе; reorder временно сдвигает номера, чтобы обойти это ограничение без collision.
            $table->unique(['manga_chapter_id', 'page_number']);
        });
    }

    /**
     * Откатывает изменение схемы. Удаление столбцов/таблиц приводит к потере данных, хранившихся только в них.
     */
    public function down(): void
    {
        Schema::dropIfExists('chapter_pages');
        Schema::dropIfExists('manga_chapters');
    }
};
