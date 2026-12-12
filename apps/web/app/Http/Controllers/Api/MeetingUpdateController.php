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
 * Ubah data rapat dari sistem lain (KF-17), misalnya saat undangan SIGAP dijadwal ulang. Hanya
 * selama rapat masih Dijadwalkan dan belum direkam; setelah itu data rapat diubah di SINORA.
 */
class MeetingUpdateController extends Controller
{
    /**
     * Ubah rapat
     *
     * Mengubah sebagian data rapat: kirim hanya kolom yang berubah, nama kolom sama dengan Buat rapat. Hanya untuk
     * rapat berstatus `scheduled` yang belum punya rekaman; setelah perekaman dimulai, data rapat diubah notulis di
     * SINORA dan permintaan ini dijawab 409. Kirim `pimpinan_email` bernilai `null` untuk melepas akun pimpinan
     * (sekaligus mematikan tanda tangan pimpinan). Pemilik token harus admin atau notulis rapat itu; selain itu 403.
     *
     * @group Rapat
     *
     * @authenticated
     *
     * @urlParam id string required ID rapat (ULID). Example: 01jb2v9k3m4n5p6q7r8s9t0vwx
     *
     * @bodyParam nama_acara string Nama acara. Example: Rapat Koordinasi Inovasi Daerah
     * @bodyParam tanggal string Tanggal rapat (YYYY-MM-DD). Example: 2026-12-16
     * @bodyParam waktu_mulai string Jam mulai (HH:MM, WITA). Example: 13:30
     * @bodyParam keterangan_waktu string Keterangan waktu yang tercetak di notula; kosongkan untuk bawaan "HH.MM WITA s.d. selesai". Example: 13.30 WITA s.d. selesai
     * @bodyParam tempat string Tempat rapat. Example: Aula Brida
     * @bodyParam pimpinan_rapat string Nama atau jabatan pimpinan rapat. Example: Kepala Bidang Inovasi
     * @bodyParam notulis_email string Email akun notulis SINORA yang aktif. Example: notulis@sinora.test
     * @bodyParam pimpinan_email string Email akun pimpinan SINORA yang aktif, atau `null` untuk melepas. Example: pimpinan@sinora.test
     * @bodyParam tanda_tangan_pimpinan boolean Notula juga ditandatangani pimpinan; butuh akun pimpinan. Example: true
     * @bodyParam keterangan_ringkas_peserta string Keterangan ringkas peserta. Example: Perwakilan bidang dan sekretariat
     * @bodyParam peserta string[] Daftar nama peserta pengganti, paling banyak 100. Example: ["Kepala Bidang Inovasi","Sekretaris Brida","Kepala Bidang Riset"]
     * @bodyParam agenda string Agenda rapat. Example: Penyusunan laporan inovasi daerah
     * @bodyParam referensi_eksternal string ID dari sistem pemanggil, unik. Example: SIGAP-UND-2026-0142
     *
     * @response 200 scenario="Rapat diubah" {"meeting_id":"01jb2v9k3m4n5p6q7r8s9t0vwx","referensi_eksternal":"SIGAP-UND-2026-0142","status":"scheduled","status_label":"Dijadwalkan","rapat":{"nama_acara":"Rapat Koordinasi Inovasi Daerah","tanggal":"2026-12-16","hari_tanggal":"Rabu, 16 Desember 2026","waktu_mulai":"13:30","waktu_pelaksanaan":"13.30 WITA s.d. selesai","tempat":"Aula Brida","pimpinan_rapat":"Kepala Bidang Inovasi","nama_notulis":"Notulis Demo","keterangan_ringkas_peserta":"Perwakilan bidang dan sekretariat","peserta":["Kepala Bidang Inovasi","Sekretaris Brida","Kepala Bidang Riset"],"agenda":"Penyusunan laporan inovasi daerah"},"notula":{"tersedia":false,"versi":null,"terbit_terakhir":null,"riwayat_terbit":[]},"dibuat_pada":"2026-12-10T09:30:00+08:00","diperbarui_pada":"2026-12-11T08:00:00+08:00","tautan":{"detail":"https://sinora.example.go.id/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx","notula":null,"dokumen":null}}
     * @response 401 scenario="Tanpa token atau token tidak dikenal" {"message":"Unauthenticated."}
     * @response 403 scenario="Akun pemilik token dinonaktifkan" {"message":"Akun pemilik token dinonaktifkan."}
     * @response 403 scenario="Token tanpa kemampuan meetings:write" {"message":"Token ini tidak punya kemampuan meetings:write. Minta admin SINORA membuat token dengan kemampuan itu."}
     * @response 404 scenario="Rapat tidak ditemukan" {"message":"Rapat tidak ditemukan."}
     * @response 409 scenario="Rapat sudah direkam atau diproses" {"message":"Rapat sudah direkam atau diproses; ubah data rapat di SINORA."}
     * @response 422 scenario="Isian tidak valid" {"message":"Referensi eksternal ini sudah dipakai rapat lain.","errors":{"referensi_eksternal":["Referensi eksternal ini sudah dipakai rapat lain."]}}
     * @response 429 scenario="Melebihi 60 permintaan per menit" {"message":"Too Many Attempts."}
     */
    public function __invoke(Request $request, Meeting $meeting): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(Gate::forUser($user)->allows('view', $meeting), 403, 'Token ini tidak berhak membaca rapat tersebut.');
        abort_unless(Gate::forUser($user)->allows('update', $meeting), 403, 'Pemilik token tidak boleh mengubah rapat ini.');
        abort_unless(MeetingApiInput::stillScheduled($meeting), 409, 'Rapat sudah direkam atau diproses; ubah data rapat di SINORA.');

        $input = $request->validate(MeetingApiInput::rules($request, $meeting), MeetingApiInput::messages());
        $meeting->fill(MeetingApiInput::attributes($input));
        $changed = array_keys($meeting->getDirty());
        $meeting->save();

        if ($changed !== []) {
            activity()
                ->performedOn($meeting)
                ->causedBy($user)
                ->event('meeting_updated')
                ->withProperties([
                    'via' => 'api',
                    'token_id' => data_get($user->currentAccessToken(), 'id'),
                    'fields' => $changed,
                    'ip' => $request->ip(),
                ])
                ->log('Data rapat diubah lewat API');
        }

        $meeting->load(ApiMeetingPayload::relations())->loadMax('minutes', 'updated_at');

        return response()->json(ApiMeetingPayload::detail($meeting, false));
    }
}
