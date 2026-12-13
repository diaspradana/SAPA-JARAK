<?php

namespace App\Services;

use Illuminate\Http\JsonResponse;

class VerificationService
{
    public function submitKasunSurvey(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Sedang direfaktor (Langkah 7)',
        ], 501);
    }
}
