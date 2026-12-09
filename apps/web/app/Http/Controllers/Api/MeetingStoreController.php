<?php

namespace App\Http\Controllers\Api;

use App\Domain\Notulensi\Formatters\ApiMeetingPayload;
use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Livewire\Meetings\MeetingForm;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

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
     * @response 403 scenario="Token tanpa kemampuan meetings:write" {"message":"Token ini tidak punya kemampuan meetings:write. Minta admin SINORA membuat token dengan kemampuan itu."}
     * @response 422 scenario="Isian tidak valid" {"message":"Kolom tempat wajib diisi.","errors":{"tempat":["Kolom tempat wajib diisi."]}}
     * @response 429 scenario="Melebihi 60 permintaan per menit" {"message":"Too Many Attempts."}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(Gate::forUser($user)->allows('create', Meeting::class), 403, 'Pemilik token tidak boleh membuat rapat.');

        $input = $request->validate([
            'nama_acara' => ['required', 'string', 'max:255'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'waktu_mulai' => ['required', 'date_format:H:i'],
            'keterangan_waktu' => ['nullable', 'string', 'max:100'],
            'tempat' => ['required', 'string', 'max:255'],
            'pimpinan_rapat' => ['required', 'string', 'max:255'],
            'notulis_email' => ['required', 'email', self::activeAccount(UserRole::Notulis)],
            'pimpinan_email' => ['nullable', 'email', self::activeAccount(UserRole::Pimpinan)],
            'tanda_tangan_pimpinan' => ['nullable', 'boolean', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                if (filter_var($value, FILTER_VALIDATE_BOOLEAN) && blank($request->input('pimpinan_email'))) {
                    $fail('Isi pimpinan_email agar pimpinan dapat menandatangani notula.');
                }
            }],
            'keterangan_ringkas_peserta' => ['nullable', 'string', 'max:255'],
            'peserta' => ['nullable', 'array', 'max:'.MeetingForm::MAX_PARTICIPANTS],
            'peserta.*' => ['nullable', 'string', 'max:255'],
            'agenda' => ['nullable', 'string', 'max:5000'],
            'referensi_eksternal' => ['nullable', 'string', 'max:100'],
        ], [
            'notulis_email.exists' => 'Email notulis bukan akun notulis SINORA yang aktif.',
            'pimpinan_email.exists' => 'Email pimpinan bukan akun pimpinan SINORA yang aktif.',
        ]);

        $reference = self::blankToNull($input['referensi_eksternal'] ?? null);
        if ($reference !== null && ($existing = Meeting::query()->where('external_ref', $reference)->first()) !== null) {
            return $this->respond($existing, 200);
        }

        $secretary = User::query()->where('email', $input['notulis_email'])->sole();
        $chair = isset($input['pimpinan_email']) ? User::query()->where('email', $input['pimpinan_email'])->sole() : null;
        $participants = array_values(array_unique(array_filter(array_map(trim(...), $input['peserta'] ?? []), fn (string $name): bool => $name !== '')));

        try {
            $meeting = Meeting::query()->create([
                'external_ref' => $reference,
                'title' => trim($input['nama_acara']),
                'date' => $input['tanggal'],
                'start_time' => $input['waktu_mulai'].':00',
                'time_label' => self::blankToNull($input['keterangan_waktu'] ?? null),
                'location' => trim($input['tempat']),
                'chair_name' => trim($input['pimpinan_rapat']),
                'chair_user_id' => $chair?->id,
                'require_chair_signature' => (bool) ($input['tanda_tangan_pimpinan'] ?? false),
                'participants_summary' => self::blankToNull($input['keterangan_ringkas_peserta'] ?? null),
                'participants' => $participants !== [] ? $participants : null,
                'agenda' => self::blankToNull($input['agenda'] ?? null),
                'secretary_user_id' => $secretary->id,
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

    private static function activeAccount(UserRole $role): Exists
    {
        return Rule::exists('users', 'email')->where('role', $role->value)->where('is_active', true);
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
