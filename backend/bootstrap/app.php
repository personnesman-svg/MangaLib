<?php
/**
 * Назначение: Точка конфигурации Laravel 12: подключает файлы маршрутов, включает stateful API для Sanctum, доверенные прокси и короткие имена middleware.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureAuthor;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

// Laravel подключает API/web/console маршруты и стандартный health endpoint /up.
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
// statefulApi включает поддержку cookie-сессии Sanctum для SPA; alias ниже используются в routes/api.php.
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // TrustProxies настроен на wildcard: приложение должно быть доступно только через контролируемый reverse proxy/внутреннюю сеть. При прямом публичном доступе следует ограничить список доверенных proxy, чтобы клиент не подменял forwarded headers.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->alias(['admin' => EnsureAdmin::class, 'author' => EnsureAuthor::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Keep Laravel's standard exception reporting and JSON negotiation.
    })->create();
