<?php
/**
 * Назначение: Middleware авторизации по роли: пропускает запрос дальше только для пользователя с ролью admin.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Проверяет, что текущий запрос отправил вошедший администратор. */
class EnsureAdmin
{
    /**
     * Останавливает запрос кодом 403, если пользователь не вошёл или его роль не равна admin; иначе передаёт управление следующему middleware/контроллеру.
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user() && $request->user()->role === 'admin', 403, 'Administrator access required.');
        return $next($request);
    }
}
