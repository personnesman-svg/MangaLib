<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AgeGate;
use Illuminate\Http\Request;

class AgeConfirmationController extends Controller
{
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
