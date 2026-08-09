<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\JwtAuthService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class JwtAuthenticateMiddleware
{
    public function __construct(private readonly JwtAuthService $jwt) {}

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (! $token) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $payload = $this->jwt->decodeAndVerify($token);
        if (! $payload || ! isset($payload['sub'])) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $user = User::query()->find($payload['sub']);
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        Auth::setUser($user);
        $request->setUserResolver(fn () => $user);
        $request->attributes->set('jwt_abilities', $payload['abilities'] ?? []);

        return $next($request);
    }
}
