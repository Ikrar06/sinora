<?php

namespace App\Http\Controllers\Api;

use App\Enums\MeetingStatus;
use App\Enums\UserRole;
use App\Livewire\Meetings\MeetingForm;
use App\Models\Meeting;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Isian rapat lewat API (buat dan ubah, KF-17): aturan sama dengan formulir Buat Notula Baru,
 * nama kolom mengikuti formulir SIGAP.
 */
final class MeetingApiInput
{
    /**
     * Aturan validasi. `$meeting` diisi saat mengubah: semua kolom boleh tidak dikirim, tetapi
     * kolom wajib yang dikirim tidak boleh kosong.
     *
     * @return array<string, mixed>
     */
    public static function rules(Request $request, ?Meeting $meeting = null): array
    {
        $required = $meeting === null ? ['required'] : ['sometimes', 'required'];
        $optional = $meeting === null ? ['nullable'] : ['sometimes', 'nullable'];

        return [
            'nama_acara' => [...$required, 'string', 'max:255'],
            'tanggal' => [...$required, 'date_format:Y-m-d'],
            'waktu_mulai' => [...$required, 'date_format:H:i'],
            'keterangan_waktu' => [...$optional, 'string', 'max:100'],
            'tempat' => [...$required, 'string', 'max:255'],
            'pimpinan_rapat' => [...$required, 'string', 'max:255'],
            'notulis_email' => [...$required, 'email', self::activeAccount(UserRole::Notulis)],
            'pimpinan_email' => [...$optional, 'email', self::activeAccount(UserRole::Pimpinan)],
            'tanda_tangan_pimpinan' => [...$optional, 'boolean', function (string $attribute, mixed $value, Closure $fail) use ($request, $meeting): void {
                $chair = $request->exists('pimpinan_email') ? $request->input('pimpinan_email') : $meeting?->chair_user_id;
                if (filter_var($value, FILTER_VALIDATE_BOOLEAN) && blank($chair)) {
                    $fail('Isi pimpinan_email agar pimpinan dapat menandatangani notula.');
                }
            }],
            'keterangan_ringkas_peserta' => [...$optional, 'string', 'max:255'],
            'peserta' => [...$optional, 'array', 'max:'.MeetingForm::MAX_PARTICIPANTS],
            'peserta.*' => ['nullable', 'string', 'max:255'],
            'agenda' => [...$optional, 'string', 'max:5000'],
            // Saat membuat, referensi yang sudah dipakai bukan galat: rapatnya dikembalikan (idempoten).
            'referensi_eksternal' => [...$optional, 'string', 'max:100', ...($meeting === null ? [] : [Rule::unique('meetings', 'external_ref')->ignore($meeting->id)])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'notulis_email.exists' => 'Email notulis bukan akun notulis SINORA yang aktif.',
            'pimpinan_email.exists' => 'Email pimpinan bukan akun pimpinan SINORA yang aktif.',
            'referensi_eksternal.unique' => 'Referensi eksternal ini sudah dipakai rapat lain.',
        ];
    }

    /**
     * Kolom model dari isian yang dikirim saja (untuk ubah sebagian).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function attributes(array $input): array
    {
        $map = [
            'nama_acara' => fn (string $v): array => ['title' => trim($v)],
            'tanggal' => fn (string $v): array => ['date' => $v],
            'waktu_mulai' => fn (string $v): array => ['start_time' => $v.':00'],
            'keterangan_waktu' => fn (?string $v): array => ['time_label' => self::blankToNull($v)],
            'tempat' => fn (string $v): array => ['location' => trim($v)],
            'pimpinan_rapat' => fn (string $v): array => ['chair_name' => trim($v)],
            'notulis_email' => fn (string $v): array => ['secretary_user_id' => User::query()->where('email', $v)->sole()->id],
            'pimpinan_email' => fn (?string $v): array => ['chair_user_id' => $v === null ? null : User::query()->where('email', $v)->sole()->id]
                + ($v === null ? ['require_chair_signature' => false] : []),
            'tanda_tangan_pimpinan' => fn (mixed $v): array => ['require_chair_signature' => (bool) $v],
            'keterangan_ringkas_peserta' => fn (?string $v): array => ['participants_summary' => self::blankToNull($v)],
            'peserta' => fn (?array $v): array => ['participants' => self::participants($v ?? [])],
            'agenda' => fn (?string $v): array => ['agenda' => self::blankToNull($v)],
            'referensi_eksternal' => fn (?string $v): array => ['external_ref' => self::blankToNull($v)],
        ];

        $attributes = [];
        foreach ($map as $key => $convert) {
            if (array_key_exists($key, $input)) {
                $attributes = $convert($input[$key]) + $attributes;
            }
        }

        return $attributes;
    }

    /**
     * Rapat hanya boleh diubah atau dihapus lewat API sebelum direkam: setelah itu datanya
     * milik notulis di SINORA.
     */
    public static function stillScheduled(Meeting $meeting): bool
    {
        return $meeting->status === MeetingStatus::Scheduled
            && ! $meeting->recordings()->exists()
            && ! $meeting->minutes()->exists();
    }

    public static function blankToNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<mixed>  $names
     * @return list<string>|null
     */
    private static function participants(array $names): ?array
    {
        $clean = array_values(array_unique(array_filter(
            array_map(fn (mixed $name): string => trim((string) $name), $names),
            fn (string $name): bool => $name !== '',
        )));

        return $clean !== [] ? $clean : null;
    }

    private static function activeAccount(UserRole $role): Exists
    {
        return Rule::exists('users', 'email')->where('role', $role->value)->where('is_active', true);
    }
}
