<?php
/**
 * Принимает явное подтверждение возраста и записывает timestamp в server-side session.
 * Само решение о доступе к 18+ контенту централизовано в Support/AgeGate,
 * чтобы одинаково проверять JSON, обложки и изображения страниц.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AgeGate;
use Illuminate\Http\Request;

/** Endpoint подтверждения 18+ для текущей cookie-сессии. */
class AgeConfirmationController extends Controller
{
    /** Требует accepted=true; срок действия подтверждения (2 часа) задаётся константой AgeGate. */
    public function store(Request $request)
    {
        $request->validate(['confirmed' => ['required', 'accepted']]);

        $request->session()->put(AgeGate::SESSION_KEY, now()->timestamp);

        return response()->json([
            'confirmed' => true,
            'expires_at' => now()->addHours(AgeGate::VALID_FOR_HOURS)->toIso8601String(),
        ]);
    }
}
