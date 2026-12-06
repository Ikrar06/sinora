<?php

namespace App\Livewire\Meetings;

use App\Domain\Notulensi\Formatters\MeetingTimeFormatter;
use App\Enums\MeetingStatus;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\User;
use App\Support\Settings;
use Closure;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Livewire\Component;

/**
 * Buat dan ubah data rapat (UC-02, KF-03). Label dan contoh isian mengikuti
 * formulir SIGAP Notulensi bagian "A. Informasi Rapat / Acara Notulensi"
 * (docs/mitra/2026-09-25_rapat-mitra-2.md). Isian wajib mengikuti UC-02:
 * acara, tanggal, waktu mulai, tempat, dan pimpinan rapat.
 *
 * Notulis menjadi notulis rapat yang ia buat; administrator memilih notulisnya
 * (KNF-03). Akses dijaga `MeetingPolicy`, di rute dan lagi saat menyimpan.
 */
class MeetingForm extends Component
{
    /** Daftar peserta dikirim ke layanan AI untuk saran nama pembicara. */
    public const MAX_PARTICIPANTS = 100;

    public ?Meeting $meeting = null;

    public string $title = '';

    public string $date = '';

    public string $startTime = '';

    public string $timeLabel = '';

    public string $location = '';

    public string $chairName = '';

    public string $chairUserId = '';

    public string $participantsSummary = '';

    public string $participants = '';

    public string $agenda = '';

    public string $secretaryUserId = '';

    /** Pimpinan ikut menandatangani notula (KF-14); bawaan dari pengaturan admin. */
    public bool $requireChairSignature = false;

    public function mount(?Meeting $meeting = null): void
    {
        $this->requireChairSignature = in_array('pimpinan', (array) Settings::get('penandatangan.default', ['notulis']), true);

        if ($meeting?->exists) {
            $this->meeting = $meeting;
            $this->title = $meeting->title;
            $this->date = $meeting->date->toDateString();
            $this->startTime = substr($meeting->start_time, 0, 5);
            $this->timeLabel = (string) $meeting->time_label;
            $this->location = $meeting->location;
            $this->chairName = (string) $meeting->chair_name;
            $this->chairUserId = (string) $meeting->chair_user_id;
            $this->participantsSummary = (string) $meeting->participants_summary;
            $this->participants = implode("\n", $meeting->participants ?? []);
            $this->agenda = (string) $meeting->agenda;
            $this->secretaryUserId = (string) $meeting->secretary_user_id;
            $this->requireChairSignature = $meeting->require_chair_signature;
        }
    }

    /**
     * Mengisi nama pimpinan dari akun yang dipilih, kecuali notulis sudah
     * menulis nama atau jabatan sendiri (misalnya "Kepala BRIDA Kota Makassar").
     */
    public function updatedChairUserId(string $value): void
    {
        $this->chairName = self::chairNameFromAccount($this->chairName, $value) ?? $this->chairName;
    }

    /**
     * Nama pimpinan dari akun yang dipilih, atau null bila nama tidak perlu diganti: akun tidak
     * ada, atau notulis sudah menulis nama/jabatan sendiri (bukan nama akun pimpinan lain).
     * Dipakai juga oleh modal "Lengkapi data rapat" di halaman rapat.
     */
    public static function chairNameFromAccount(string $currentName, string $userId): ?string
    {
        $chair = $userId === '' ? null : User::query()
            ->where('role', UserRole::Pimpinan)->where('is_active', true)->whereKey($userId)->first();

        if ($chair === null) {
            return null;
        }

        $current = trim($currentName);
        $writtenByHand = $current !== ''
            && ! User::query()->where('role', UserRole::Pimpinan)->where('name', $current)->exists();

        return $writtenByHand ? null : $chair->name;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'date' => ['required', 'date_format:Y-m-d'],
            'startTime' => ['required', 'date_format:H:i'],
            'timeLabel' => ['nullable', 'string', 'max:100'],
            'location' => ['required', 'string', 'max:255'],
            'chairName' => ['required', 'string', 'max:255'],
            'chairUserId' => ['nullable', self::activeUserWithRole(UserRole::Pimpinan)],
            'participantsSummary' => ['nullable', 'string', 'max:255'],
            'participants' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                $names = self::parseParticipants((string) $value);

                if (count($names) > self::MAX_PARTICIPANTS) {
                    $fail('Daftar peserta paling banyak '.self::MAX_PARTICIPANTS.' nama.');
                } elseif (max(array_map(mb_strlen(...), $names) ?: [0]) > 255) {
                    $fail('Setiap nama peserta paling panjang 255 karakter.');
                }
            }],
            'agenda' => ['nullable', 'string', 'max:5000'],
            'secretaryUserId' => $this->choosesSecretary()
                ? ['required', self::activeUserWithRole(UserRole::Notulis)]
                : ['nullable'],
            'requireChairSignature' => ['boolean', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value && $this->chairUserId === '' && ! $this->signersLocked()) {
                    $fail('Pilih akun pimpinan agar pimpinan dapat menandatangani notula.');
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'title' => 'nama acara',
            'date' => 'hari dan tanggal',
            'startTime' => 'waktu mulai',
            'timeLabel' => 'keterangan waktu',
            'location' => 'tempat',
            'chairName' => 'pimpinan rapat',
            'chairUserId' => 'akun pimpinan',
            'participantsSummary' => 'keterangan ringkas peserta',
            'participants' => 'daftar peserta',
            'agenda' => 'agenda',
            'secretaryUserId' => 'notulis',
            'requireChairSignature' => 'tanda tangan pimpinan',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'chairUserId.exists' => 'Pilih akun pimpinan yang aktif.',
            'secretaryUserId.exists' => 'Pilih akun notulis yang aktif.',
        ];
    }

    public function save(): void
    {
        if ($this->meeting === null) {
            $this->authorize('create', Meeting::class);
        } else {
            $this->authorize('update', $this->meeting);
        }

        $this->validate();

        $participants = self::parseParticipants($this->participants);
        $attributes = [
            'title' => trim($this->title),
            'date' => $this->date,
            // Disimpan lengkap agar sama di MySQL dan SQLite, dan tidak terbaca berubah saat disunting.
            'start_time' => $this->startTime.':00',
            'time_label' => self::nullIfBlank($this->timeLabel),
            'location' => trim($this->location),
            'chair_name' => trim($this->chairName),
            'chair_user_id' => $this->chairUserId !== '' ? (int) $this->chairUserId : null,
            'participants_summary' => self::nullIfBlank($this->participantsSummary),
            'participants' => $participants !== [] ? $participants : null,
            'agenda' => self::nullIfBlank($this->agenda),
        ];

        if ($this->choosesSecretary()) {
            $attributes['secretary_user_id'] = (int) $this->secretaryUserId;
        }

        // Penanda tangan tidak berubah selama notula menunggu tanda tangan (UC-08).
        if ($this->signersLocked()) {
            unset($attributes['chair_user_id'], $attributes['secretary_user_id']);
        } else {
            $attributes['require_chair_signature'] = $this->requireChairSignature;
        }

        if ($this->meeting === null) {
            $meeting = Meeting::query()->create($attributes + [
                'secretary_user_id' => Auth::id(),
                'created_by' => Auth::id(),
                'status' => MeetingStatus::Scheduled,
            ]);
            activity()->performedOn($meeting)->event('meeting_created')->log('Rapat dibuat');
            Flux::toast(variant: 'success', text: 'Rapat dibuat.');
        } else {
            $meeting = $this->meeting->fill($attributes);
            $changed = array_keys($meeting->getDirty());
            $meeting->save();

            if ($changed !== []) {
                activity()->performedOn($meeting)->event('meeting_updated')
                    ->withProperties(['fields' => $changed])
                    ->log('Data rapat diubah');
            }
            Flux::toast(variant: 'success', text: 'Data rapat disimpan.');
        }

        $this->redirectRoute('meetings.show', ['meeting' => $meeting], navigate: true);
    }

    /**
     * Akun notulis, akun pimpinan, dan kewajiban tanda tangan pimpinan dikunci
     * selama notula menunggu tanda tangan.
     */
    public function signersLocked(): bool
    {
        return $this->meeting?->currentMinute?->status === MinuteStatus::AwaitingSignature;
    }

    /**
     * Administrator memilih notulis rapat; notulis selalu mencatat rapatnya sendiri.
     */
    public function choosesSecretary(): bool
    {
        return Auth::user()?->isAdmin() ?? false;
    }

    /**
     * Satu nama per baris; baris kosong dan nama ganda dibuang.
     *
     * @return list<string>
     */
    public static function parseParticipants(string $text): array
    {
        $names = array_map(trim(...), preg_split('/\R/u', $text) ?: []);

        return array_values(array_unique(array_filter($names, fn (string $name): bool => $name !== '')));
    }

    public static function activeUserWithRole(UserRole $role): Exists
    {
        return Rule::exists('users', 'id')->where('role', $role->value)->where('is_active', true);
    }

    private static function nullIfBlank(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    public function render(): View
    {
        return view('livewire.meetings.meeting-form', [
            'chairOptions' => User::query()->where('role', UserRole::Pimpinan)->where('is_active', true)
                ->orderBy('name')->get(['id', 'name', 'jabatan']),
            'secretaryOptions' => $this->choosesSecretary()
                ? User::query()->where('role', UserRole::Notulis)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
                : collect(),
            'secretaryName' => $this->meeting?->secretary->name ?? Auth::user()?->name,
            'defaultTimeLabel' => MeetingTimeFormatter::waktuPelaksanaan($this->startTime !== '' ? $this->startTime : 'HH.MM'),
        ])->title($this->meeting !== null ? 'Ubah Data Rapat' : 'Buat Notula Baru');
    }
}
