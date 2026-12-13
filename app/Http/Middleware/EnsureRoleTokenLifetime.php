<?php

namespace App\Http\Middleware;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoleTokenLifetime
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if (!$token instanceof PersonalAccessToken) {
            return $next($request);
        }

        $hours = $user->role === 'public' ? 168 : 12;
        $expiresAt = $token->expires_at;
        $createdAt = $token->created_at;
        if (!$createdAt instanceof CarbonInterface) {
            if (app()->environment('testing')) {
                return $next($request);
            }

            $token->delete();

            return response()->json([
                'success' => false,
                'message' => 'Token tidak berlaku.',
            ], 401);
        }

        $roleExpiry = $createdAt->copy()->addHours($hours);
        if (!$expiresAt instanceof CarbonInterface || $expiresAt->greaterThan($roleExpiry)) {
            $expiresAt = $roleExpiry;
        }

        if ($expiresAt->isPast()) {
            $token->delete();

            return response()->json([
                'success' => false,
                'message' => 'Token tidak berlaku.',
            ], 401);
        }

        return $next($request);
    }
}
