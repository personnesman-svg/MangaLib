<?php
/**
 * Назначение: Добавляет владельца тайтла и поля модерации; существующим опубликованным тайтлам выставляет статус approved и дату первой публикации. Метод up() применяет изменение; down() пытается его отменить.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Анонимная миграция, которую Laravel запускает по имени файла и записывает в таблицу migrations. */
return new class extends Migration {
    /**
     * Добавляет владельца и поля модерации к тайтлам. Backfill переводит уже опубликованные записи в approved и сохраняет первую дату публикации, чтобы после миграции существующий публичный каталог не исчез.
     */
    public function up(): void
    {
        Schema::table('manga_titles', function (Blueprint $table) {
            $table->foreignId('owner_user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
            $table->string('review_status', 20)->default('draft')->index();
            $table->timestamp('first_published_at')->nullable()->index();
            $table->text('review_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
        });

        DB::table('manga_titles')->where('is_published', true)->update([
            'review_status' => 'approved',
            'first_published_at' => DB::raw('COALESCE(updated_at, created_at)'),
        ]);
    }

    /**
     * Откатывает изменение схемы. Удаление столбцов/таблиц приводит к потере данных, хранившихся только в них.
     */
    public function down(): void
    {
        Schema::table('manga_titles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_user_id');
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropIndex(['review_status']);
            $table->dropIndex(['first_published_at']);
            $table->dropColumn(['review_status', 'review_note', 'reviewed_at', 'first_published_at']);
        });
    }
};
