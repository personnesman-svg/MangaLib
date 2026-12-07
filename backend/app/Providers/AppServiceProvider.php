<?php
/**
 * Глобальные настройки приложения, которые не принадлежат конкретному контроллеру.
 * Здесь регистрируются именованные rate limiters, подключённые к маршрутам login/register.
 */

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/** Регистрация общих сервисов и правил ограничения частоты запросов. */
class AppServiceProvider extends ServiceProvider
{
    /** В проекте нет дополнительных singleton/binding: общие правила запросов регистрируются в boot(). */
    public function register(): void
    {
        // Оставлено пустым намеренно; сюда добавляются только общеприложенческие container bindings.
    }

    /** Регистрирует именованные rate limiters, на которые ссылаются auth-маршруты. */
    public function boot(): void
    {
        // Два независимых лимита затрудняют и массовый перебор с одного IP, и распределённый перебор одного email.
        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(20)->by('login-ip:' . $request->ip()),
                Limit::perMinute(5)->by('login-email:' . hash('sha256', $email)),
            ];
        });

        // Регистрация ограничена по IP и по хешу нормализованного email; сам email не включается в ключ limiter.
        RateLimiter::for('register', function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));

            return [
                Limit::perHour(10)->by('register-ip:' . $request->ip()),
                Limit::perDay(3)->by('register-email:' . hash('sha256', $email)),
            ];
        });

        // Публичные JSON endpoints ограничены отдельно от изображений, чтобы обычный просмотр каталога не исчерпывал лимит читалки.
        RateLimiter::for('public-read', function (Request $request) {
            return Limit::perMinute(300)->by('public-read-ip:' . $request->ip());
        });

        // Читалка делает много отдельных запросов страниц; лимит выше, но всё равно ограничивает автоматический массовый скачивающий трафик.
        RateLimiter::for('public-images', function (Request $request) {
            return Limit::perMinute(600)->by('public-images-ip:' . $request->ip());
        });
    }
}
