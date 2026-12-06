<?php
/**
 * Назначение: Создаёт справочник жанров и pivot-таблицу для связи тайтлов с жанрами многие-ко-многим. Метод up() применяет изменение; down() пытается его отменить.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Анонимная миграция, которую Laravel запускает по имени файла и записывает в таблицу migrations. */
return new class extends Migration {
    /**
     * Создаёт общий справочник жанров и pivot-связь manga_titles ↔ genres. Уникальность name/slug не допускает дубли справочника, составной primary key предотвращает повторную привязку одного жанра к одному тайтлу; удаление родителя чистит pivot.
     */
    public function up(): void
    {
        Schema::create('genres', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->timestamps();
        });
        Schema::create('genre_manga_title', function (Blueprint $table) {
            $table->foreignId('manga_title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('genre_id')->constrained()->cascadeOnDelete();
            $table->primary(['manga_title_id', 'genre_id']);
        });
    }

    /**
     * Откатывает изменение схемы. Удаление столбцов/таблиц приводит к потере данных, хранившихся только в них.
     */
    public function down(): void
    {
        Schema::dropIfExists('genre_manga_title');
        Schema::dropIfExists('genres');
    }
};
