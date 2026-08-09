<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckJwtAbilitiesMiddleware
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $userAbilities = $request->attributes->get('jwt_abilities', []);

        foreach ($abilities as $ability) {
            if (! in_array($ability, $userAbilities, true) && ! in_array('*', $userAbilities, true)) {
                return response()->json(['message' => 'Invalid token ability.'], 403);
            }
        }

        return $next($request);
    }
}
