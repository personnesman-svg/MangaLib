<?php
/**
 * Назначение: Eloquent-модель заявки автора; связывает заявку с заявителем и администратором, который её рассмотрел.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Модель записи заявки на авторство. */
class AuthorApplication extends Model
{
    protected $fillable = [
        'user_id', 'pen_name', 'portfolio_url', 'social_links', 'motivation',
        'status', 'admin_note', 'reviewed_by', 'reviewed_at',
    ];

    /**
     * Указывает Eloquent преобразовывать reviewed_at из значения БД в объект даты/времени.
     */
    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    /**
     * Связь belongsTo с пользователем, который отправил заявку.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Связь belongsTo с администратором, который принял решение; внешний ключ называется reviewed_by.
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
