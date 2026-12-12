<?php

namespace App\Http\Controllers\Api;

use App\Domain\Notulensi\Formatters\ApiMeetingPayload;
use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Detail satu rapat untuk sistem lain (KF-17): data rapat, status notula, dan riwayat terbit.
 */
class MeetingShowController extends Controller
{
    /**
     * Detail rapat
     *
     * Sama dengan satu baris daftar rapat, ditambah daftar peserta, agenda, dan riwayat semua versi yang
     * pernah terbit (terbaru dulu). Dipakai untuk memeriksa apakah notula sudah bisa diambil atau sudah terbit.
     *
     * @group Rapat
     *
     * @authenticated
     *
     * @urlParam id string required ID rapat (ULID, 26 karakter), sama dengan `meeting_id` di daftar rapat. Example: 01jb2v9k3m4n5p6q7r8s9t0vwx
     *
     * @response 200 scenario="Detail rapat" {"meeting_id":"01jb2v9k3m4n5p6q7r8s9t0vwx","referensi_eksternal":"SIGAP-UND-2026-0142","status":"final","status_label":"Final","rapat":{"nama_acara":"Rapat Koordinasi Inovasi Daerah","tanggal":"2026-12-08","hari_tanggal":"Selasa, 8 Desember 2026","waktu_mulai":"09:00","waktu_pelaksanaan":"09.00 WITA s.d. selesai","tempat":"Ruang Rapat Lantai 2","pimpinan_rapat":"Kepala Bidang Inovasi","nama_notulis":"Notulis Demo","keterangan_ringkas_peserta":"Perwakilan bidang dan sekretariat","peserta":["Kepala Bidang Inovasi","Sekretaris Brida"],"agenda":"Penyusunan laporan inovasi daerah"},"notula":{"tersedia":true,"versi":1,"terbit_terakhir":{"versi":1,"nomor_dokumen":"NTL-000007","diterbitkan_pada":"2026-12-08T15:42:10+08:00","sha256":"9f2c4e0b7a1d3c5e8f6a2b4d6c8e0f1a3b5c7d9e1f2a4b6c8d0e2f4a6b8c0d2e","kode_verifikasi":"K7M2QX9P","url_verifikasi":"https://sinora.example.go.id/v/K7M2QX9P"},"riwayat_terbit":[{"versi":1,"nomor_dokumen":"NTL-000007","diterbitkan_pada":"2026-12-08T15:42:10+08:00","sha256":"9f2c4e0b7a1d3c5e8f6a2b4d6c8e0f1a3b5c7d9e1f2a4b6c8d0e2f4a6b8c0d2e","kode_verifikasi":"K7M2QX9P","url_verifikasi":"https://sinora.example.go.id/v/K7M2QX9P"}]},"dibuat_pada":"2026-12-07T10:12:00+08:00","diperbarui_pada":"2026-12-08T15:42:10+08:00","tautan":{"detail":"https://sinora.example.go.id/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx","notula":"https://sinora.example.go.id/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx/minutes","dokumen":"https://sinora.example.go.id/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx/document"}}
     * @response 401 scenario="Tanpa token atau token tidak dikenal" {"message":"Unauthenticated."}
     * @response 403 scenario="Akun pemilik token dinonaktifkan" {"message":"Akun pemilik token dinonaktifkan."}
     * @response 403 scenario="Token tidak berhak membaca rapat ini" {"message":"Token ini tidak berhak membaca rapat tersebut."}
     * @response 404 scenario="Rapat tidak ditemukan" {"message":"Rapat tidak ditemukan."}
     * @response 429 scenario="Melebihi 60 permintaan per menit" {"message":"Too Many Attempts."}
     *
     * @responseField rapat.peserta string[] Daftar nama peserta, satu nama per butir.
     * @responseField rapat.agenda string Agenda rapat; `null` bila tidak diisi.
     * @responseField notula.riwayat_terbit object[] Semua versi yang pernah terbit, terbaru dulu.
     */
    public function __invoke(Request $request, Meeting $meeting): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(Gate::forUser($user)->allows('view', $meeting), 403, 'Token ini tidak berhak membaca rapat tersebut.');

        $meeting->load(ApiMeetingPayload::relations())->loadMax('minutes', 'updated_at');
        $available = ApiMeetingPayload::availableMeetingIds([$meeting]);

        activity()
            ->performedOn($meeting)
            ->causedBy($user)
            ->event('api_meeting_read')
            ->withProperties(['token_id' => data_get($user->currentAccessToken(), 'id'), 'ip' => $request->ip()])
            ->log('Detail rapat dibaca lewat API');

        return response()->json(ApiMeetingPayload::detail($meeting, isset($available[$meeting->id])));
    }
}
