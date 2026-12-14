<?php

namespace App\Http\Controllers\Api;

use App\Domain\Notulensi\Formatters\ApiMeetingPayload;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cek token (KF-17): sistem pemanggil memastikan token dan kemampuannya benar sebelum
 * sinkronisasi pertama, tanpa perlu tahu ID rapat.
 */
class TokenShowController extends Controller
{
    /**
     * Cek token
     *
     * Mengembalikan nama token, kemampuannya, dan pemiliknya. Berlaku untuk token apa pun yang masih aktif, tanpa
     * kemampuan khusus. Pakai untuk menguji koneksi dan token saat memasang integrasi.
     *
     * @group Token
     *
     * @authenticated
     *
     * @response 200 scenario="Token aktif" {"nama_token":"SIGAP","kemampuan":["minutes:read","meetings:write"],"pemilik":{"nama":"Admin SINORA","peran":"admin","peran_label":"Administrator"},"dibuat_pada":"2026-12-10T09:00:00+08:00","berlaku_sampai":null}
     * @response 401 scenario="Tanpa token, token dicabut, atau token tidak dikenal" {"message":"Unauthenticated."}
     * @response 403 scenario="Akun pemilik token dinonaktifkan" {"message":"Akun pemilik token dinonaktifkan."}
     * @response 429 scenario="Melebihi 60 permintaan per menit" {"message":"Too Many Attempts."}
     *
     * @responseField nama_token string Nama token yang diberikan admin saat membuatnya.
     * @responseField kemampuan string[] Kemampuan token: `minutes:read` (membaca), `meetings:write` (membuat, mengubah, dan menghapus rapat Dijadwalkan).
     * @responseField pemilik.nama string Nama akun pemilik token; rapat yang terlihat mengikuti hak akun ini.
     * @responseField pemilik.peran string Peran akun pemilik: `admin`, `notulis`, atau `pimpinan`.
     * @responseField pemilik.peran_label string Nama peran untuk ditampilkan.
     * @responseField dibuat_pada string Waktu token dibuat (ISO 8601, WITA).
     * @responseField berlaku_sampai string|null Waktu token kedaluwarsa; `null` bila berlaku sampai dicabut admin.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $token = $user->currentAccessToken();

        return response()->json([
            'nama_token' => $token->name,
            'kemampuan' => array_values((array) $token->abilities),
            'pemilik' => [
                'nama' => $user->name,
                'peran' => $user->role->value,
                'peran_label' => $user->role->label(),
            ],
            'dibuat_pada' => ApiMeetingPayload::iso($token->created_at),
            'berlaku_sampai' => ApiMeetingPayload::iso($token->expires_at),
        ]);
    }
}
