<?php
/**
 * Назначение: Eloquent-модель главы; принадлежит тайтлу и содержит упорядоченный список страниц.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Модель главы и её страниц. */
class MangaChapter extends Model
{
    // В БД номер хранится DECIMAL(10,3); наружу его следует отдавать через display_number, чтобы не показывать лишние нули.
    protected $fillable = ['manga_title_id', 'number', 'name', 'is_published', 'published_at'];

    /** Возвращает номер главы без незначащих десятичных нулей для API и интерфейса. */
    public function getDisplayNumberAttribute(): string
    {
        return self::formatNumber($this->number);
    }

    /**
     * Приводит DECIMAL к отображаемой строке, не преобразуя значение во float:
     * это сохраняет точность номера главы и убирает только конечные нули.
     */
    public static function formatNumber(string|int|float|null $value): string
    {
        if ($value === null || $value === '') {
            return '0';
        }

        $formatted = (string) $value;
        if (str_contains($formatted, '.')) {
            $formatted = rtrim(rtrim($formatted, '0'), '.');
        }

        return $formatted === '' ? '0' : $formatted;
    }

    /**
     * Преобразует флаг публикации в boolean, а published_at — в объект даты/времени.
     */
    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'published_at' => 'datetime'];
    }

    /**
     * Возвращает тайтл, которому принадлежит глава.
     */
    public function title(): BelongsTo
    {
        return $this->belongsTo(MangaTitle::class, 'manga_title_id');
    }

    /**
     * Возвращает страницы главы в порядке page_number, чтобы читалка показывала их последовательно.
     */
    public function pages(): HasMany
    {
        return $this->hasMany(ChapterPage::class, 'manga_chapter_id')->orderBy('page_number');
    }
}
