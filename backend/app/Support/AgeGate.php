<?php

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AgeGate
{
    public const SESSION_KEY = 'age_confirmed_at';
    public const VALID_FOR_HOURS = 2;

    public static function isConfirmed(Request $request): bool
    {
        if (!$request->hasSession()) {
            return false;
        }

        $confirmedAt = (int) $request->session()->get(self::SESSION_KEY, 0);

        return $confirmedAt >= now()->subHours(self::VALID_FOR_HOURS)->timestamp;
    }

    public static function requiredResponse(): JsonResponse
    {
        return response()->json([
            'code' => 'age_confirmation_required',
            'message' => 'Для просмотра этого материала необходимо подтвердить, что вам исполнилось 18 лет.',
        ], 403);
    }

    public static function responseFor(Request $request, string $ageRating): ?JsonResponse
    {
        if ($ageRating === '18+' && !self::isConfirmed($request)) {
            return self::requiredResponse();
        }

        return null;
    }
}
