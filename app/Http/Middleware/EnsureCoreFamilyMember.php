<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCoreFamilyMember
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();

        if (! $member instanceof User || ! $member->is_family_member) {
            throw new AuthorizationException(
                'Akses hanya tersedia untuk credential anggota keluarga inti.'
            );
        }

        return $next($request);
    }
}
