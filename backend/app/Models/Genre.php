<?php
/**
 * Назначение: Eloquent-модель жанра и связь многие-ко-многим с тайтлами.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Модель элемента справочника жанров. */
class Genre extends Model
{
    protected $fillable = ['name', 'slug'];

    /**
     * Связь многие-ко-многим с тайтлами через pivot-таблицу genre_manga_title.
     */
    public function titles(): BelongsToMany
    {
        return $this->belongsToMany(MangaTitle::class, 'genre_manga_title');
    }
}
