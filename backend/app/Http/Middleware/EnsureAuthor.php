<?php
/**
 * Назначение: Middleware авторизации по роли: пропускает запрос дальше только для пользователя с ролью author.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Проверяет, что текущий запрос отправил вошедший автор. */
class EnsureAuthor
{
    /**
     * Останавливает запрос кодом 403, если пользователь не вошёл или его роль не равна author; иначе передаёт управление дальше.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user() && $request->user()->role === 'author', 403, 'Approved author access required.');
        return $next($request);
    }
}
