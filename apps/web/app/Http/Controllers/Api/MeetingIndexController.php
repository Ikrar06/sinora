<?php

namespace App\Http\Controllers\Api;

use App\Domain\Notulensi\Formatters\ApiMeetingPayload;
use App\Enums\MeetingStatus;
use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Daftar rapat untuk sistem lain (KF-17): menemukan ID rapat tanpa menyalin dari
 * alamat halaman, dan sinkronisasi berkala lewat `diperbarui_sejak` (pengganti webhook
 * KF-18 yang ditunda). Isi daftar memakai aturan `Meeting::visibleTo()`.
 */
class MeetingIndexController extends Controller
{
    /**
     * Daftar rapat
     *
     * Mengembalikan rapat yang boleh dilihat pemilik token, terbaru dulu (tanggal rapat), dengan status notula
     * dan tautan ke endpoint lain. Untuk sinkronisasi berkala, simpan waktu permintaan terakhir lalu kirim
     * sebagai `diperbarui_sejak`; hanya rapat yang rapatnya, notulanya, atau dokumen terbitnya berubah sejak
     * waktu itu yang dikembalikan.
     *
     * @group Rapat
     *
     * @authenticated
     *
     * @queryParam status string Saring status rapat, beberapa nilai dipisah koma: `scheduled`, `recording`, `processing`, `failed`, `draft_ready`, `awaiting_signature`, `final`. Example: final,awaiting_signature
     * @queryParam dari string Tanggal rapat paling awal (YYYY-MM-DD). Example: 2026-12-01
     * @queryParam sampai string Tanggal rapat paling akhir (YYYY-MM-DD). Example: 2026-12-31
     * @queryParam q string Cari di nama acara, tempat, atau pimpinan rapat. Example: inovasi
     * @queryParam referensi string Cari rapat dengan referensi eksternal tertentu (ID dari sistem pemanggil). Example: SIGAP-UND-2026-0142
     * @queryParam diperbarui_sejak string Hanya rapat yang berubah sejak waktu ini (ISO 8601). Example: 2026-12-08T00:00:00+08:00
     * @queryParam per_halaman integer Jumlah rapat per halaman, 1 sampai 100. Bawaan 20. Example: 20
     * @queryParam halaman integer Nomor halaman, mulai 1. Example: 1
     *
     * @response 200 scenario="Daftar rapat" {"data":[{"meeting_id":"01jb2v9k3m4n5p6q7r8s9t0vwx","referensi_eksternal":"SIGAP-UND-2026-0142","status":"final","status_label":"Final","rapat":{"nama_acara":"Rapat Koordinasi Inovasi Daerah","tanggal":"2026-12-08","hari_tanggal":"Selasa, 8 Desember 2026","waktu_mulai":"09:00","waktu_pelaksanaan":"09.00 WITA s.d. selesai","tempat":"Ruang Rapat Lantai 2","pimpinan_rapat":"Kepala Bidang Inovasi","nama_notulis":"Notulis Demo","keterangan_ringkas_peserta":"Perwakilan bidang dan sekretariat"},"notula":{"tersedia":true,"versi":1,"terbit_terakhir":{"versi":1,"nomor_dokumen":"NTL-000007","diterbitkan_pada":"2026-12-08T15:42:10+08:00","sha256":"9f2c4e0b7a1d3c5e8f6a2b4d6c8e0f1a3b5c7d9e1f2a4b6c8d0e2f4a6b8c0d2e","kode_verifikasi":"K7M2QX9P","url_verifikasi":"https://sinora.example.go.id/v/K7M2QX9P"}},"dibuat_pada":"2026-12-07T10:12:00+08:00","diperbarui_pada":"2026-12-08T15:42:10+08:00","tautan":{"detail":"https://sinora.example.go.id/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx","notula":"https://sinora.example.go.id/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx/minutes","dokumen":"https://sinora.example.go.id/api/v1/meetings/01jb2v9k3m4n5p6q7r8s9t0vwx/document"}}],"meta":{"halaman":1,"per_halaman":20,"total":1,"halaman_terakhir":1},"tautan":{"sebelumnya":null,"berikutnya":null}}
     * @response 401 scenario="Tanpa token atau token tidak dikenal" {"message":"Unauthenticated."}
     * @response 403 scenario="Akun pemilik token dinonaktifkan" {"message":"Akun pemilik token dinonaktifkan."}
     * @response 422 scenario="Parameter tidak valid" {"message":"status.0 yang dipilih tidak sah.","errors":{"status.0":["status.0 yang dipilih tidak sah."]}}
     * @response 429 scenario="Melebihi 60 permintaan per menit" {"message":"Too Many Attempts."}
     *
     * @responseField data object[] Rapat pada halaman ini.
     * @responseField data[].meeting_id string ID rapat (ULID).
     * @responseField data[].referensi_eksternal string Referensi dari sistem pemanggil saat rapat dibuat lewat API; `null` bila dibuat di SINORA.
     * @responseField data[].status string Status rapat.
     * @responseField data[].status_label string Status rapat dalam bahasa Indonesia.
     * @responseField data[].rapat object Kolom rapat dengan nama formulir SIGAP, ditambah `tanggal` (YYYY-MM-DD) dan `waktu_mulai` (HH:MM).
     * @responseField data[].notula.tersedia boolean `true` bila notula bisa diambil lewat endpoint notula.
     * @responseField data[].notula.versi integer Versi notula aktif; `null` bila belum ada notula.
     * @responseField data[].notula.terbit_terakhir object Dokumen terbit terakhir (nomor, waktu, SHA-256, kode dan alamat verifikasi); `null` bila belum pernah terbit.
     * @responseField data[].diperbarui_pada string Perubahan terakhir pada rapat, notula, atau dokumen terbitnya (ISO 8601, WITA).
     * @responseField data[].tautan object Alamat endpoint detail, notula, dan dokumen; `null` bila belum tersedia.
     * @responseField meta object Halaman sekarang, jumlah per halaman, total rapat, dan halaman terakhir.
     * @responseField tautan object Alamat halaman sebelumnya dan berikutnya; `null` bila tidak ada.
     */
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $input = $request->validate([
            'status' => ['nullable', 'string', 'max:200'],
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:dari'],
            'q' => ['nullable', 'string', 'max:100'],
            'referensi' => ['nullable', 'string', 'max:100'],
            'diperbarui_sejak' => ['nullable', 'date'],
            'per_halaman' => ['nullable', 'integer', 'min:1', 'max:100'],
            'halaman' => ['nullable', 'integer', 'min:1'],
        ]);
        $statuses = array_values(array_filter(array_map(trim(...), explode(',', (string) ($input['status'] ?? '')))));
        validator(['status' => $statuses], ['status.*' => [Rule::enum(MeetingStatus::class)]])->validate();

        $since = isset($input['diperbarui_sejak'])
            ? Carbon::parse($input['diperbarui_sejak'])->timezone(config('app.timezone'))
            : null;

        $meetings = Meeting::query()
            ->visibleTo($user)
            ->with(ApiMeetingPayload::relations())
            ->withMax('minutes', 'updated_at')
            ->when($statuses !== [], fn (Builder $q) => $q->whereIn('status', $statuses))
            ->when(isset($input['dari']), fn (Builder $q) => $q->whereDate('date', '>=', $input['dari']))
            ->when(isset($input['sampai']), fn (Builder $q) => $q->whereDate('date', '<=', $input['sampai']))
            ->when(isset($input['referensi']), fn (Builder $q) => $q->where('external_ref', $input['referensi']))
            ->when(isset($input['q']), function (Builder $q) use ($input): void {
                $term = '%'.$input['q'].'%';
                $q->where(fn (Builder $w) => $w->where('title', 'like', $term)
                    ->orWhere('location', 'like', $term)
                    ->orWhere('chair_name', 'like', $term));
            })
            ->when($since !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('updated_at', '>=', $since)
                ->orWhereHas('minutes', fn (Builder $m) => $m->where('updated_at', '>=', $since))
                ->orWhereHas('publishedDocuments', fn (Builder $d) => $d->where('published_at', '>=', $since))))
            ->orderByDesc('date')
            ->orderByDesc('start_time')
            ->orderByDesc('created_at')
            ->orderBy('id')
            ->paginate((int) ($input['per_halaman'] ?? 20), ['*'], 'halaman')
            ->withQueryString();

        $available = ApiMeetingPayload::availableMeetingIds($meetings->items());

        activity()
            ->causedBy($user)
            ->event('api_meetings_listed')
            ->withProperties([
                'token_id' => data_get($user->currentAccessToken(), 'id'),
                'filters' => array_filter($input, fn ($value): bool => $value !== null),
                'count' => count($meetings->items()),
                'ip' => $request->ip(),
            ])
            ->log('Daftar rapat dibaca lewat API');

        return response()->json([
            'data' => array_map(
                fn (Meeting $meeting): array => ApiMeetingPayload::summary($meeting, isset($available[$meeting->id])),
                $meetings->items(),
            ),
            'meta' => [
                'halaman' => $meetings->currentPage(),
                'per_halaman' => $meetings->perPage(),
                'total' => $meetings->total(),
                'halaman_terakhir' => $meetings->lastPage(),
            ],
            'tautan' => [
                'sebelumnya' => $meetings->previousPageUrl(),
                'berikutnya' => $meetings->nextPageUrl(),
            ],
        ]);
    }
}
