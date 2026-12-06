<?php
/**
 * Назначение: Добавляет дополнительные метаданные произведения: оригинальные названия, автора, художника, год, тип, возрастной рейтинг и цветность. Метод up() применяет изменение; down() пытается его отменить.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Анонимная миграция, которую Laravel запускает по имени файла и записывает в таблицу migrations. */
return new class extends Migration {
    /**
     * Расширяет тайтл поисковыми/редакционными метаданными. alternative_names — JSON-массив, release_year индексируется для фильтров, content_type и age_rating ограничены enum, цветность хранится boolean.
     */
    public function up(): void
    {
        Schema::table('manga_titles', function (Blueprint $table) {
            $table->string('original_name', 190)->nullable();
            $table->json('alternative_names')->nullable();
            $table->string('author', 190)->nullable();
            $table->string('artist', 190)->nullable();
            $table->unsignedSmallInteger('release_year')->nullable()->index();
            $table->enum('content_type', ['manga', 'manhwa', 'manhua', 'comic', 'webtoon', 'novel'])->default('manga')->index();
            $table->enum('age_rating', ['all', '12+', '16+', '18+'])->default('16+');
            $table->boolean('is_colored')->default(false);
        });
    }

    /**
     * Откатывает изменение схемы. Удаление столбцов/таблиц приводит к потере данных, хранившихся только в них.
     */
    public function down(): void
    {
        Schema::table('manga_titles', function (Blueprint $table) {
            $table->dropIndex(['release_year']);
            $table->dropIndex(['content_type']);
            $table->dropColumn(['original_name', 'alternative_names', 'author', 'artist', 'release_year', 'content_type', 'age_rating', 'is_colored']);
        });
    }
};
