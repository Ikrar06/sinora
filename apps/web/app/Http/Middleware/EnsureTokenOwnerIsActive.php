<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API integrasi (KF-17, KF-19): token milik akun yang dinonaktifkan administrator
 * ditolak di semua endpoint `/api/v1`. Menonaktifkan akun di menu Pengguna juga
 * mencabut tokennya, tetapi token lama atau akun yang dinonaktifkan lewat jalan
 * lain tetap harus berhenti bekerja.
 *
 * Berbeda dari `EnsureUserIsActive` (grup `web`), di sini tidak ada sesi yang
 * diakhiri: permintaan cukup dijawab 403.
 */
class EnsureTokenOwnerIsActive
{
    public const MESSAGE = 'Akun pemilik token dinonaktifkan.';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->is_active) {
            return response()->json(['message' => self::MESSAGE], 403);
        }

        return $next($request);
    }
}
