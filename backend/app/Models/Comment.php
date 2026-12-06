<?php
/**
 * Назначение: Eloquent-модель комментария; поддерживает автора, тайтл, родительский комментарий и ответы.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Модель комментария и древовидных ответов. */
class Comment extends Model
{
    // is_visible не принимается из пользовательской формы создания; менять это поле может только административный API модерации.
    protected $fillable = ['user_id', 'manga_title_id', 'parent_id', 'content', 'is_visible', 'edited_at'];
    /**
     * Преобразует is_visible в PHP boolean, чтобы проверки видимости были однозначными.
     */
    protected function casts(): array { return ['is_visible' => 'boolean', 'edited_at' => 'datetime']; }
    /**
     * Возвращает автора комментария.
     */
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    /**
     * Возвращает тайтл, под которым опубликован комментарий.
     */
    public function title(): BelongsTo { return $this->belongsTo(MangaTitle::class, 'manga_title_id'); }
    /**
     * Возвращает родительский комментарий, если текущая запись является ответом.
     */
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_id'); }
    /**
     * Возвращает ответы на этот комментарий; фактическая фильтрация видимости задаётся запросом контроллера.
     */
    public function replies(): HasMany { return $this->hasMany(self::class, 'parent_id'); }
}
