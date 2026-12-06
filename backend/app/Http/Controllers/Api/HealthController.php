<?php
/**
 * Минимальный liveness endpoint для Docker healthcheck и внешнего reverse proxy.
 * Отвечает только статусом приложения и намеренно не проверяет/не раскрывает MySQL,
 * Redis, env-переменные или внутренние адреса сервисов.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** Минимальный публичный health endpoint без раскрытия конфигурации и состояния внутренних сервисов. */
class HealthController extends Controller
{
    /** Формат ответа стабилен и пригоден для machine check: HTTP 200 и {status: ok}. */
    public function __invoke(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }
}
