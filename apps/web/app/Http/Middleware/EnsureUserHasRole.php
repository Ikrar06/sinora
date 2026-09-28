<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi rute ke peran tertentu (KF-02). Dipakai lewat alias `role`,
 * misalnya `->middleware('role:notulis,pimpinan')`. Pasang setelah `auth`;
 * otorisasi per rapat tetap lewat Policy (A6.11).
 */
class EnsureUserHasRole
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowed = array_map(UserRole::from(...), $roles);

        $user = $request->user();

        abort_unless($user !== null && $user->hasRole(...$allowed), 403);

        return $next($request);
    }
}
