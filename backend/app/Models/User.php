<?php
/**
 * Назначение: Eloquent-модель пользователя: безопасные для массового заполнения поля, роль, закладки, история чтения, комментарии и заявки.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Модель учётной записи и её отношений с контентом. */
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    // Роль намеренно не входит в fillable: обычное массовое присваивание не должно менять права пользователя.
    protected $fillable = ['name', 'email', 'password'];
    protected $hidden = ['password', 'remember_token'];
    /**
     * Преобразует email_verified_at к дате, а пароль при сохранении автоматически хеширует.
     */
    protected function casts(): array { return ['email_verified_at' => 'datetime', 'password' => 'hashed']; }

    /**
     * Связь пользователя с его закладками; withTimestamps сохраняет время добавления/обновления связи.
     */
    public function bookmarks(): BelongsToMany
    {
        return $this->belongsToMany(MangaTitle::class, 'bookmarks')->withTimestamps();
    }
    /**
     * Все записи прогресса чтения пользователя.
     */
    public function readingProgress(): HasMany { return $this->hasMany(ReadingProgress::class); }
    /**
     * Все комментарии, созданные пользователем.
     */
    public function comments(): HasMany { return $this->hasMany(Comment::class); }
    /**
     * Все заявки пользователя на получение роли автора.
     */
    public function authorApplications(): HasMany { return $this->hasMany(AuthorApplication::class); }
    /**
     * Все тайтлы, созданные пользователем как автором; внешний ключ owner_user_id.
     */
    public function mangaTitles(): HasMany { return $this->hasMany(MangaTitle::class, 'owner_user_id'); }
}
