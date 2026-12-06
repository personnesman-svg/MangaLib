<?php
/**
 * Назначение: Eloquent-модель одной страницы главы; хранит номер страницы и путь к изображению.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Модель изображения-страницы главы. */
class ChapterPage extends Model
{
    protected $fillable = ['manga_chapter_id', 'page_number', 'image_path'];

    /**
     * Возвращает главу, к которой относится данная страница.
     */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(MangaChapter::class, 'manga_chapter_id');
    }
}
