<?php
/**
 * Назначение: Создаёт закладки, историю чтения и комментарии с внешними ключами и индексами. Метод up() применяет изменение; down() пытается его отменить.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Анонимная миграция, которую Laravel запускает по имени файла и записывает в таблицу migrations. */
return new class extends Migration {
    /**
     * Создаёт закладки, последнюю позицию чтения и древовидные комментарии. Составные ключи/UNIQUE предотвращают дубли bookmark и reading_progress для пары user+title; внешние ключи задают поведение удаления связанных записей.
     */
    public function up(): void {
        Schema::create('bookmarks', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manga_title_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            // Pivot PK гарантирует одну закладку на пользователя и тайтл.
            $table->primary(['user_id', 'manga_title_id']);
        });
        Schema::create('reading_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manga_title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manga_chapter_id')->nullable()->constrained('manga_chapters')->nullOnDelete();
            $table->unsignedInteger('page_number')->default(1);
            $table->timestamp('last_read_at')->nullable()->index();
            $table->timestamps();
            // История хранит одну актуальную позицию на пользователя и тайтл; POST progress обновляет её, а не создаёт строку на каждый просмотр.
            $table->unique(['user_id', 'manga_title_id']);
        });
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('manga_title_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('comments')->cascadeOnDelete();
            $table->text('content');
            $table->boolean('is_visible')->default(true)->index();
            $table->timestamps();
            $table->index(['manga_title_id', 'created_at']);
        });
    }
    /**
     * Откатывает изменение схемы. Удаление столбцов/таблиц приводит к потере данных, хранившихся только в них.
     */
    public function down(): void {
        Schema::dropIfExists('comments');
        Schema::dropIfExists('reading_progress');
        Schema::dropIfExists('bookmarks');
    }
};
