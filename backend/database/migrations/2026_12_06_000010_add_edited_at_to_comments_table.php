<?php
/**
 * Добавляет nullable edited_at для отличия первоначального текста комментария от его редакции.
 * Поле выставляют CommentController и AdminCommentController только при изменении content.
 * down() удаляет метаданные редактирования, поэтому откат после публикации требует учёта этих данных.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Создаёт nullable timestamp рядом с content; старые комментарии остаются корректными и не считаются отредактированными. */
    /** Добавляет nullable timestamp: null означает, что исходный текст комментария ещё не редактировали. */
    public function up(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('content');
        });
    }

    /** Удаляет метаданные редактирования при откате миграции. */
    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });
    }
};
