<?php
/**
 * Общая политика доступа к материалам с age_rating=18+.
 * Timestamp хранится в сессии Laravel, а не в localStorage: сервер сам принимает решение
 * для JSON, обложек и изображений страниц. Подтверждение автоматически устаревает через 2 часа.
 */

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Единая точка проверки подтверждения возраста. */
final class AgeGate
{
    public const SESSION_KEY = 'age_confirmed_at';
    public const VALID_FOR_HOURS = 2;

    /** Возвращает true только при наличии актуального timestamp в текущей серверной сессии. */
    public static function isConfirmed(Request $request): bool
    {
        if (!$request->hasSession()) {
            return false;
        }

        $confirmedAt = (int) $request->session()->get(self::SESSION_KEY, 0);

        return $confirmedAt >= now()->subHours(self::VALID_FOR_HOURS)->timestamp;
    }

    /** Стандартизированный ответ, по которому frontend показывает экран подтверждения возраста. */
    public static function requiredResponse(): JsonResponse
    {
        return response()->json([
            'code' => 'age_confirmation_required',
            'message' => 'Для просмотра этого материала необходимо подтвердить, что вам исполнилось 18 лет.',
        ], 403);
    }

    /** Возвращает 403 для неподтверждённого 18+ материала; null означает, что запрос можно продолжать. */
    public static function responseFor(Request $request, string $ageRating): ?JsonResponse
    {
        if ($ageRating === '18+' && !self::isConfirmed($request)) {
            return self::requiredResponse();
        }

        return null;
    }
}
