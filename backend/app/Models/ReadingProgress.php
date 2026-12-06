<?php
/**
 * Назначение: Eloquent-модель прогресса чтения пользователя: последний открытый тайтл, глава, страница и время чтения.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Модель последней позиции чтения пользователя. */
class ReadingProgress extends Model
{
    protected $fillable = ['user_id', 'manga_title_id', 'manga_chapter_id', 'page_number', 'last_read_at'];
    /**
     * Преобразует last_read_at в объект даты/времени.
     */
    protected function casts(): array { return ['last_read_at' => 'datetime']; }
    /**
     * Возвращает пользователя, которому принадлежит позиция чтения.
     */
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    /**
     * Возвращает тайтл, для которого сохранён прогресс.
     */
    public function title(): BelongsTo { return $this->belongsTo(MangaTitle::class, 'manga_title_id'); }
    /**
     * Возвращает последнюю прочитанную главу; связь может быть пустой после удаления главы.
     */
    public function chapter(): BelongsTo { return $this->belongsTo(MangaChapter::class, 'manga_chapter_id'); }
}
