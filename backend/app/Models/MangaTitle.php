<?php
/**
 * Назначение: Eloquent-модель тайтла манги; хранит метаданные публикации и связи с владельцем, модератором, жанрами, главами и комментариями.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Модель произведения/тайтла в каталоге. */
class MangaTitle extends Model
{
    // AUDIT: SEC-05 — fillable содержит служебные поля публикации/владения; контроллеры должны передавать только проверенные данные.
    protected $fillable = ['owner_user_id', 'slug', 'name', 'original_name', 'alternative_names', 'description', 'author', 'artist', 'release_year', 'content_type', 'age_rating', 'is_colored', 'cover_path', 'status', 'is_published', 'view_count', 'review_status', 'review_note', 'reviewed_by', 'reviewed_at', 'first_published_at'];
    /**
     * Преобразует JSON-массив, флаги, счётчик и даты к типам PHP.
     */
    protected function casts(): array { return ['is_published' => 'boolean', 'view_count' => 'integer', 'release_year' => 'integer', 'alternative_names' => 'array', 'is_colored' => 'boolean', 'reviewed_at' => 'datetime', 'first_published_at' => 'datetime']; }
    /**
     * Возвращает пользователя-владельца тайтла; owner_user_id может быть null.
     */
    public function owner() { return $this->belongsTo(User::class, 'owner_user_id'); }
    /**
     * Возвращает администратора, который последним рассмотрел тайтл.
     */
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
    /**
     * Связь многие-ко-многим со справочником жанров.
     */
    public function genres(): BelongsToMany { return $this->belongsToMany(Genre::class, 'genre_manga_title'); }
    /**
     * Возвращает главы этого тайтла.
     */
    public function chapters(): HasMany { return $this->hasMany(MangaChapter::class); }
    /**
     * Возвращает комментарии к этому тайтлу.
     */
    public function comments(): HasMany { return $this->hasMany(Comment::class); }
}
