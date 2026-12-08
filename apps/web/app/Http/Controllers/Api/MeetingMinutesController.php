<?php

namespace App\Http\Controllers\Api;

use App\Domain\Notulensi\Formatters\SigapMinutesPayload;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * API baca-saja KF-17: `GET /api/v1/meetings/{id}/minutes`.
 *
 * Mengembalikan versi yang terakhir terbit bila ada (dokumen resmi, juga saat
 * revisinya sedang disunting). Bila belum pernah terbit, mengembalikan notula
 * aktif selama tidak ada bagian bertanda yang belum dikonfirmasi; aturan ini
 * sama dengan kunci Salin Teks (KF-11, KF-24). Setiap akses dicatat (KNF-08).
 *
 * Anotasi di metode `__invoke` dibaca Scribe untuk `docs/api/` (`composer docs:api`).
 */
class MeetingMinutesController extends Controller
{
    /**
     * Ambil notula rapat
     *
     * Mengembalikan metadata rapat dengan nama kolom formulir SIGAP dan bagian Jalannya Rapat.
     * Bila notula sudah terbit, yang dikembalikan adalah versi terbit terakhir (juga saat revisinya
     * sedang disunting). Bila belum pernah terbit, yang dikembalikan adalah draf aktif, dengan syarat
     * semua bagian bertanda sudah dikonfirmasi notulis.
     *
     * @group Notula
     *
     * @authenticated
     *
     * @urlParam meeting_id string required ID rapat (ULID, 26 karakter), terlihat di alamat halaman rapat. Example: 01jb2v9k3m4n5p6q7r8s9t0vwx
     *
     * @response 200 scenario="Notula terbit" {"meeting_id":"01jb2v9k3m4n5p6q7r8s9t0vwx","status":"final","versi":1,"nomor_dokumen":"NTL-000007","diterbitkan_pada":"2026-12-08T15:42:10+08:00","rapat":{"nama_acara":"Rapat Koordinasi Inovasi Daerah","hari_tanggal":"Selasa, 8 Desember 2026","waktu_pelaksanaan":"09.00 WITA s.d. selesai","tempat":"Ruang Rapat Lantai 2","pimpinan_rapat":"Kepala Bidang Inovasi","nama_notulis":"Notulis Demo","keterangan_ringkas_peserta":"Perwakilan bidang dan sekretariat"},"jalannya_rapat":{"teks":"1. Rapat dibuka oleh pimpinan rapat pada pukul 09.00 WITA.\n2. Pimpinan rapat memaparkan agenda penyusunan laporan inovasi daerah.","paragraf":["Rapat dibuka oleh pimpinan rapat pada pukul 09.00 WITA.","Pimpinan rapat memaparkan agenda penyusunan laporan inovasi daerah."]}}
     * @response 401 scenario="Tanpa token atau token tidak dikenal" {"message":"Unauthenticated."}
     * @response 403 scenario="Token tidak berhak membaca rapat ini" {"message":"Token ini tidak berhak membaca rapat tersebut."}
     * @response 404 scenario="Rapat belum punya notula" {"message":"Notula rapat ini belum tersedia."}
     * @response 409 scenario="Masih ada bagian bertanda yang belum dikonfirmasi" {"message":"Notula masih memiliki bagian bertanda yang belum dikonfirmasi notulis."}
     * @response 429 scenario="Melebihi 60 permintaan per menit" {"message":"Too Many Attempts."}
     *
     * @responseField meeting_id string ID rapat (ULID).
     * @responseField status string Status notula: `draft`, `awaiting_signature`, atau `final` (versi terbit).
     * @responseField versi integer Nomor versi notula; revisi setelah terbit menaikkan nomor ini.
     * @responseField nomor_dokumen string Nomor dokumen terbit; `null` bila belum pernah terbit.
     * @responseField diterbitkan_pada string Waktu terbit format ISO 8601 zona WITA; `null` bila belum pernah terbit.
     * @responseField rapat object Metadata rapat dengan nama kolom formulir SIGAP.
     * @responseField rapat.nama_acara string Nama acara.
     * @responseField rapat.hari_tanggal string Hari dan tanggal dalam format Indonesia.
     * @responseField rapat.waktu_pelaksanaan string Waktu pelaksanaan seperti yang tercetak di notula.
     * @responseField rapat.tempat string Tempat rapat; `null` bila tidak diisi.
     * @responseField rapat.pimpinan_rapat string Nama atau jabatan pimpinan rapat; `null` bila tidak diisi.
     * @responseField rapat.nama_notulis string Nama notulis.
     * @responseField rapat.keterangan_ringkas_peserta string Keterangan ringkas peserta; `null` bila tidak diisi.
     * @responseField jalannya_rapat object Bagian Jalannya Rapat.
     * @responseField jalannya_rapat.teks string Seluruh paragraf sebagai satu teks bernomor, dipisah baris baru; sama persis dengan hasil tombol Salin Teks.
     * @responseField jalannya_rapat.paragraf string[] Paragraf tanpa nomor, berurutan.
     */
    public function __invoke(Request $request, Meeting $meeting, MinuteReview $review): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->is_active, 403, 'Akun pemilik token dinonaktifkan.');
        abort_unless(Gate::forUser($user)->allows('view', $meeting), 403, 'Token ini tidak berhak membaca rapat tersebut.');

        $document = $meeting->publishedDocuments()->with('minute')->latest('published_at')->latest('id')->first();
        $minute = $document->minute ?? $meeting->currentMinute;

        if ($minute === null) {
            return response()->json(['message' => 'Notula rapat ini belum tersedia.'], 404);
        }
        if ($document === null && $review->sigapText($minute) === null) {
            return response()->json(['message' => 'Notula masih memiliki bagian bertanda yang belum dikonfirmasi notulis.'], 409);
        }

        activity()
            ->performedOn($meeting)
            ->causedBy($user)
            ->event('api_minutes_read')
            ->withProperties([
                // TransientToken (sesi web) tidak punya id.
                'token_id' => data_get($user->currentAccessToken(), 'id'),
                'minute_id' => $minute->id,
                'version' => $minute->version,
                'ip' => $request->ip(),
            ])
            ->log('Notula dibaca lewat API');

        return response()->json(SigapMinutesPayload::build($meeting, $minute, $document));
    }
}
