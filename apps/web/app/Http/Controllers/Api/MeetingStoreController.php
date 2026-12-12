<?php

namespace App\Http\Controllers\Api;

use App\Domain\Notulensi\Formatters\ApiMeetingPayload;
use App\Enums\MeetingStatus;
use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Buat rapat dari sistem lain (KF-17), misalnya dari undangan SIGAP, agar data rapat tidak
 * diketik dua kali. Hanya membuat rapat berstatus Dijadwalkan; perekaman, tinjauan, dan tanda
 * tangan tetap di SINORA. Butuh token dengan kemampuan `meetings:write`.
 */
class MeetingStoreController extends Controller
{
    public const ABILITY = 'meetings:write';

    /**
     * Buat rapat
     *
     * Membuat rapat berstatus `scheduled` dengan notulis dan (opsional) akun pimpinan yang dipilih lewat email
     * akun SINORA. Aturan isian sama dengan formulir Buat Notula Baru. Kirim `referensi_eksternal` (misalnya
     * ID undangan SIGAP) agar pengiriman ulang aman: bila referensi itu sudah dipakai, rapat yang sudah ada
     * dikembalikan dengan status 200 tanpa membuat rapat baru.
     *
     * @group Rapat
     *
     * @authenticated
     *
     * @bodyParam nama_acara string required Nama acara. Example: Rapat Koordinasi Inovasi Daerah
     * @bodyParam tanggal string required Tanggal rapat (YYYY-MM-DD). Example: 2026-12-15
     * @bodyParam waktu_mulai string required Jam mulai (HH:MM, WITA). Example: 09:00
     * @bodyParam keterangan_waktu string Keterangan waktu yang tercetak di notula; bawaan "HH.MM WITA s.d. selesai". Example: 09.00 WITA s.d. 12.00 WITA
     * @bodyParam tempat string required Tempat rapat. Example: Ruang Rapat Lantai 2
     * @bodyParam pimpinan_rapat string required Nama atau jabatan pimpinan rapat seperti yang tercetak di notula. Example: Kepala Bidang Inovasi
     * @bodyParam notulis_email string required Email akun notulis SINORA yang aktif; notulis ini yang merekam dan menyusun notula. Example: notulis@sinora.test
     * @bodyParam pimpinan_email string Email akun pimpinan SINORA yang aktif, bila pimpinan ikut melihat atau menandatangani notula. Example: pimpinan@sinora.test
     * @bodyParam tanda_tangan_pimpinan boolean Notula juga ditandatangani pimpinan; wajib disertai `pimpinan_email`. Bawaan `false`. Example: true
     * @bodyParam keterangan_ringkas_peserta string Keterangan ringkas peserta. Example: Perwakilan bidang dan sekretariat
     * @bodyParam peserta string[] Daftar nama peserta, paling banyak 100. Example: ["Kepala Bidang Inovasi","Sekretaris Brida"]
     * @bodyParam agenda string Agenda rapat. Example: Penyusunan laporan inovasi daerah
     * @bodyParam referensi_eksternal string ID dari sistem pemanggil, unik; mencegah rapat ganda saat permintaan dikirim ulang. Example: SIGAP-UND-2026-0142
     *
     * @response 201 scenario="Rapat dibuat" {"meeting_id":"01jb2v9k3m4n5p6q7r8s9t0vwx","referensi_eksternal":"SIGAP-UND-2026-0142","status":"scheduled","status_label":"Dijadwalkan","rapat":{"nama_acara":"Rapat Koordinasi Inovasi Daerah","tanggal":"2026-12-15","hari_tanggal":"Selasa, 15 Desember 2026","waktu_mulai":"09:00","waktu_pelaksanaan":"09.00 WITA s.d. selesai","tempat":"Ruang Rapat Lantai 2","pimpinan_rapat":"Kepala Bidang Inovasi","nama_notulis":"Notulis Demo","keterangan_ringkas_peserta":"Perwakilan bidang dan sekretariat","peserta":["Kepala Bidang Inovasi","Sekretaris Brida"],"agenda":"Penyusunan laporan inovasi daerah"},"notula":{"tersedia":false,"versi":null,"terbit_terakhir":null,"riwayat_terbit":[]},"dibuat_pada":"2026-12-10T09:30:00+08:00","diperbarui_pada":"2026-12-10T09:30:00+08:00","tautan":{"detail":"https://sinora.example.go.id/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx","notula":null,"dokumen":null}}
     * @response 200 scenario="Referensi eksternal sudah dipakai: rapat yang ada dikembalikan" {"meeting_id":"01jb2v9k3m4n5p6q7r8s9t0vwx","referensi_eksternal":"SIGAP-UND-2026-0142","status":"scheduled"}
     * @response 401 scenario="Tanpa token atau token tidak dikenal" {"message":"Unauthenticated."}
     * @response 403 scenario="Akun pemilik token dinonaktifkan" {"message":"Akun pemilik token dinonaktifkan."}
     * @response 403 scenario="Token tanpa kemampuan meetings:write" {"message":"Token ini tidak punya kemampuan meetings:write. Minta admin SINORA membuat token dengan kemampuan itu."}
     * @response 422 scenario="Isian tidak valid" {"message":"Kolom tempat wajib diisi.","errors":{"tempat":["Kolom tempat wajib diisi."]}}
     * @response 429 scenario="Melebihi 60 permintaan per menit" {"message":"Too Many Attempts."}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(Gate::forUser($user)->allows('create', Meeting::class), 403, 'Pemilik token tidak boleh membuat rapat.');

        $input = $request->validate(MeetingApiInput::rules($request), MeetingApiInput::messages());

        $reference = MeetingApiInput::blankToNull($input['referensi_eksternal'] ?? null);
        if ($reference !== null && ($existing = Meeting::query()->where('external_ref', $reference)->first()) !== null) {
            return $this->respond($existing, 200);
        }

        try {
            $meeting = Meeting::query()->create(MeetingApiInput::attributes($input) + [
                'external_ref' => $reference,
                'require_chair_signature' => false,
                'created_by' => $user->id,
                'status' => MeetingStatus::Scheduled,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dua permintaan dengan referensi sama tiba bersamaan: kembalikan yang menang.
            return $this->respond(Meeting::query()->where('external_ref', $reference)->sole(), 200);
        }

        activity()
            ->performedOn($meeting)
            ->causedBy($user)
            ->event('meeting_created')
            ->withProperties([
                'via' => 'api',
                'token_id' => data_get($user->currentAccessToken(), 'id'),
                'external_ref' => $reference,
                'ip' => $request->ip(),
            ])
            ->log('Rapat dibuat lewat API');

        return $this->respond($meeting, 201);
    }

    private function respond(Meeting $meeting, int $status): JsonResponse
    {
        $meeting->load(ApiMeetingPayload::relations())->loadMax('minutes', 'updated_at');
        $available = ApiMeetingPayload::availableMeetingIds([$meeting]);

        return response()
            ->json(ApiMeetingPayload::detail($meeting, isset($available[$meeting->id])), $status)
            ->header('Location', route('api.v1.meetings.show', $meeting));
    }
}
