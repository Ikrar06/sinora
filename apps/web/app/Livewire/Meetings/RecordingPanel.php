<?php

namespace App\Livewire\Meetings;

use App\Domain\Notulensi\Ai\AiJobRetry;
use App\Domain\Notulensi\Ai\AiJobStarter;
use App\Domain\Notulensi\Ai\AiJobSync;
use App\Domain\Notulensi\Ai\AiPublicUrl;
use App\Domain\Notulensi\Ai\AiServiceClient;
use App\Domain\Notulensi\Ai\AiServiceError;
use App\Domain\Notulensi\Ai\AiTokenIssuer;
use App\Domain\Notulensi\Exceptions\CannotRetryAiJob;
use App\Domain\Notulensi\Exceptions\CannotStartAiJob;
use App\Enums\AiJobStatus;
use App\Enums\RecordingSource;
use App\Enums\UploadStatus;
use App\Jobs\ProcessRecording;
use App\Models\AiJob;
use App\Models\Meeting;
use App\Models\Recording;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Throwable;

/**
 * Bagian Rekaman di halaman rapat (ROLE_A_WEB.md A6.1, A6.3; UC-04, UC-05).
 * Peramban mengunggah audio langsung ke layanan AI (`resources/js/ai-upload/`)
 * dengan token `upload` dari `tokenUnggah()`; web hanya mencatat `upload_id`
 * dan memeriksa status `ready` dengan kunci server. "Proses" membuat pekerjaan
 * AI dari rekaman yang siap, dan progresnya dipantau lewat `wire:poll`.
 * Pekerjaan yang gagal di layanan AI bisa dilanjutkan dari tahap terakhir
 * (`lanjutkan()`, KF-21) atau diproses dari awal.
 */
class RecordingPanel extends Component
{
    /** Batas permintaan token per pengguna per menit. */
    private const TOKEN_LIMIT = 30;

    /** Jeda minimum antar-sinkron status dari halaman, dalam detik. */
    private const SYNC_INTERVAL_SECONDS = 5;

    private const NOT_CONFIGURED = 'Layanan AI belum dikonfigurasi. Hubungi admin.';

    public Meeting $meeting;

    public function mount(Meeting $meeting): void
    {
        $this->meeting = $meeting;
    }

    /**
     * Token JWT scope `upload` untuk peramban (maksimal 15 menit).
     *
     * @return array{token?: string, expires_at?: int, ai_url?: string, error?: string}
     */
    #[Renderless]
    public function tokenUnggah(): array
    {
        return $this->token('upload');
    }

    /**
     * Token JWT scope `live` untuk transkrip live di peramban (KF-05, B6.3). Token hanya diperiksa
     * saat WebSocket dibuka; transkrip live hanya pratinjau dan tidak disimpan.
     *
     * @return array{token?: string, expires_at?: int, ai_url?: string, error?: string}
     */
    #[Renderless]
    public function tokenLive(): array
    {
        return $this->token('live');
    }

    /**
     * Pemberitahuan perekaman disetujui notulis sebelum mikrofon dibuka (KNF-10); dicatat ke log audit.
     */
    #[Renderless]
    public function setujuiPerekaman(): void
    {
        $this->authorize('manageRecordings', $this->meeting);

        activity()
            ->performedOn($this->meeting)
            ->causedBy(Auth::user())
            ->event('recording_consent')
            ->withProperties(['ip' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 255)])
            ->log('Pemberitahuan perekaman disetujui');
    }

    /**
     * @return array{token?: string, expires_at?: int, ai_url?: string, error?: string}
     */
    private function token(string $scope): array
    {
        $this->authorize('manageRecordings', $this->meeting);

        $key = 'ai-token-unggah:'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, self::TOKEN_LIMIT)) {
            return ['error' => 'Terlalu banyak permintaan token. Coba lagi sebentar lagi.'];
        }
        RateLimiter::hit($key, 60);

        $aiUrl = AiPublicUrl::for(request()->getHost());
        if ($aiUrl === null) {
            return ['error' => self::NOT_CONFIGURED];
        }

        try {
            $token = app(AiTokenIssuer::class)->issue($this->meeting->id, $scope);
        } catch (AiServiceError) {
            return ['error' => self::NOT_CONFIGURED];
        }

        return [
            'token' => $token,
            'expires_at' => now()->getTimestamp() + AiTokenIssuer::MAX_TTL_SECONDS,
            'ai_url' => $aiUrl,
        ];
    }

    /**
     * Mencatat unggahan yang baru dibuat peramban di layanan AI.
     *
     * @return array{error?: string}
     */
    #[Renderless]
    public function daftarkan(string $uploadId, string $filename, string $mime, ?int $size = null, string $sumber = 'upload'): array
    {
        $this->authorize('manageRecordings', $this->meeting);

        $validator = Validator::make(
            ['upload_id' => $uploadId, 'filename' => $filename, 'mime' => $mime, 'size' => $size, 'sumber' => $sumber],
            [
                'upload_id' => ['required', 'regex:/^upl_[A-Za-z0-9]+$/', 'max:255'],
                'filename' => ['required', 'string', 'max:255'],
                'mime' => ['required', 'regex:/^(audio|video)\/[A-Za-z0-9.+-]+(;.*)?$/', 'max:255'],
                // Rekaman langsung (A6.2) belum tahu ukurannya; diisi dari layanan AI saat selesai.
                'size' => [$sumber === 'live' ? 'nullable' : 'required', 'integer', 'min:1'],
                'sumber' => ['required', 'in:upload,live'],
            ],
        );
        if ($validator->fails()) {
            return ['error' => 'Data unggahan tidak valid.'];
        }

        $existing = Recording::query()->where('ai_upload_id', $uploadId)->first();
        if ($existing instanceof Recording) {
            return $existing->meeting_id === $this->meeting->id ? [] : ['error' => 'Unggahan ini tercatat di rapat lain.'];
        }

        $this->meeting->recordings()->create([
            'source' => RecordingSource::from($sumber),
            'ai_upload_id' => $uploadId,
            'filename' => $filename,
            'mime' => $mime,
            'size_bytes' => $size,
            'upload_status' => UploadStatus::Receiving,
            'playback_ready' => false,
        ]);

        activity()
            ->performedOn($this->meeting)
            ->event($sumber === 'live' ? 'recording_started' : 'recording_upload_started')
            ->withProperties(['upload_id' => $uploadId, 'filename' => $filename, 'size_bytes' => $size])
            ->log($sumber === 'live' ? 'Perekaman langsung dimulai' : 'Unggah rekaman dimulai');

        return [];
    }

    /**
     * Dipanggil peramban setelah `complete`; status diperiksa ulang ke layanan
     * AI dengan kunci server sebelum rekaman dianggap siap.
     *
     * @return array{error?: string}
     */
    public function selesai(string $uploadId): array
    {
        $this->authorize('manageRecordings', $this->meeting);

        $recording = $this->meeting->recordings()->where('ai_upload_id', $uploadId)->first();
        if (! $recording instanceof Recording) {
            return ['error' => 'Rekaman tidak ditemukan di rapat ini.'];
        }

        try {
            $status = app(AiServiceClient::class)->uploadStatus($uploadId);
        } catch (AiServiceError $e) {
            Log::warning('Status unggahan tidak dapat diperiksa.', ['upload_id' => $uploadId, 'code' => $e->errorCode]);

            return ['error' => 'Status rekaman belum dapat diperiksa ke layanan AI. Coba lagi.'];
        }

        if (($status['meeting_id'] ?? null) !== $this->meeting->id || ($status['status'] ?? null) !== 'ready') {
            return ['error' => 'Rekaman belum siap di layanan AI.'];
        }

        $recording->update([
            'size_bytes' => is_int($status['received_bytes'] ?? null) ? $status['received_bytes'] : $recording->size_bytes,
            'duration_ms' => is_int($status['duration_ms'] ?? null) ? $status['duration_ms'] : null,
            'sha256' => is_string($status['sha256'] ?? null) ? $status['sha256'] : null,
            'upload_status' => UploadStatus::Ready,
            'playback_ready' => (bool) ($status['playback_ready'] ?? false),
        ]);

        activity()
            ->performedOn($this->meeting)
            ->event('recording_uploaded')
            ->withProperties(['upload_id' => $uploadId, 'recording_id' => $recording->id])
            ->log('Rekaman diunggah');

        return [];
    }

    /**
     * Membuat pekerjaan AI dari semua rekaman yang siap (urut unggah) lalu
     * mengirimnya lewat antrean (`ProcessRecording`).
     */
    public function proses(): void
    {
        $this->authorize('manageRecordings', $this->meeting);

        $uploadIds = $this->meeting->recordings()
            ->where('upload_status', UploadStatus::Ready)
            ->whereNull('purged_at')
            ->orderBy('id')
            ->pluck('ai_upload_id')
            ->filter()
            ->values()
            ->all();

        if ($uploadIds === []) {
            Flux::toast(variant: 'danger', text: 'Belum ada rekaman yang siap diproses.');

            return;
        }

        try {
            $job = app(AiJobStarter::class)->prepare($this->meeting, $uploadIds);
        } catch (CannotStartAiJob $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        } catch (AiServiceError $e) {
            Log::warning('Pekerjaan AI tidak dapat dibuat.', ['meeting_id' => $this->meeting->id, 'code' => $e->errorCode]);
            Flux::toast(variant: 'danger', text: $e->errorCode === 'not_configured' ? self::NOT_CONFIGURED : 'Layanan AI tidak dapat dihubungi. Coba lagi.');

            return;
        }

        ProcessRecording::dispatch($job->id);
        Flux::toast(variant: 'success', text: 'Rekaman dikirim untuk diproses.');
        $this->dispatch('rapat-diperbarui');
    }

    /**
     * Melanjutkan pekerjaan terakhir yang gagal dari tahap terakhir yang
     * berhasil (KF-21), tanpa membuat pekerjaan baru.
     */
    public function lanjutkan(): void
    {
        $this->authorize('manageRecordings', $this->meeting);

        $job = $this->latestJob();
        $user = Auth::user();
        if (! $job instanceof AiJob || ! $user instanceof User) {
            Flux::toast(variant: 'danger', text: 'Belum ada pemrosesan untuk dilanjutkan.');

            return;
        }

        try {
            app(AiJobRetry::class)->retry($job, $user);
        } catch (CannotRetryAiJob $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        } catch (AiServiceError $e) {
            Log::warning('Pekerjaan AI tidak dapat dilanjutkan.', ['ai_job_id' => $job->id, 'code' => $e->errorCode]);
            Flux::toast(variant: 'danger', text: $e->errorCode === 'not_configured' ? self::NOT_CONFIGURED : 'Layanan AI tidak dapat dihubungi. Coba lagi.');

            return;
        }

        Flux::toast(variant: 'success', text: 'Pemrosesan dilanjutkan dari tahap terakhir.');
        $this->dispatch('rapat-diperbarui');
    }

    /**
     * Menghapus audio satu rekaman di layanan AI (`DELETE /v1/uploads/{id}`). Baris rekaman
     * tetap ada dengan status Terhapus sebagai jejak; transkrip dan notula tidak berubah.
     */
    public function hapusRekaman(int $recordingId): void
    {
        $this->authorize('deleteRecordings', $this->meeting);

        $recording = $this->meeting->recordings()->whereKey($recordingId)->first();
        if (! $recording instanceof Recording || $recording->purged_at !== null || $recording->upload_status === UploadStatus::Deleted) {
            return;
        }

        try {
            AiServiceClient::fromConfig()->deleteUpload($recording->ai_upload_id);
        } catch (AiServiceError $e) {
            // 404: unggahan sudah tidak ada di layanan AI; cukup tandai terhapus.
            if ($e->httpStatus !== 404) {
                Log::warning('Rekaman tidak dapat dihapus.', ['recording_id' => $recording->id, 'code' => $e->errorCode]);
                Flux::toast(variant: 'danger', text: match ($e->errorCode) {
                    'upload_in_use' => 'Rekaman sedang dipakai pemrosesan AI. Coba lagi setelah pemrosesan selesai.',
                    'not_configured' => self::NOT_CONFIGURED,
                    default => 'Layanan AI tidak dapat dihubungi. Rekaman belum dihapus, coba lagi.',
                });

                return;
            }
        }

        $recording->update(['purged_at' => now(), 'upload_status' => UploadStatus::Deleted, 'playback_ready' => false]);
        activity()
            ->performedOn($this->meeting)
            ->event('recording_deleted')
            ->withProperties(['recording_id' => $recording->id, 'upload_id' => $recording->ai_upload_id, 'filename' => $recording->filename])
            ->log('Audio rekaman dihapus');

        Flux::toast(variant: 'success', text: 'Rekaman dihapus.');
        $this->dispatch('rapat-diperbarui');
    }

    /**
     * Dipanggil `wire:poll` selama pekerjaan terakhir belum selesai. Status
     * diambil dari layanan AI paling sering sekali per 5 detik per pekerjaan,
     * dan hanya satu permintaan yang berjalan pada satu waktu.
     */
    public function perbaruiStatus(): void
    {
        $job = $this->latestJob();
        if (! $job instanceof AiJob || $job->external_job_id === null || ! $this->needsPolling($job)) {
            return;
        }

        if (! Cache::add("ai-job-poll:{$job->id}", true, self::SYNC_INTERVAL_SECONDS)) {
            return;
        }

        $before = [$job->status, $job->result_imported_at];

        try {
            Cache::lock("ai-job-sync:{$job->id}", 60)->get(fn () => app(AiJobSync::class)->refresh($job));
        } catch (Throwable $e) {
            Log::warning('Sinkron status pekerjaan AI dari halaman gagal.', ['ai_job_id' => $job->id, 'error' => $e->getMessage()]);
        }

        $job->refresh();
        if ($before !== [$job->status, $job->result_imported_at]) {
            // Status rapat dan tombol editor di halaman induk ikut berubah.
            $this->dispatch('rapat-diperbarui');
        }
    }

    public function render(): View
    {
        $recordings = $this->meeting->recordings()->orderBy('id')->get();
        $job = $this->latestJob();
        $canManage = Gate::allows('manageRecordings', $this->meeting);

        return view('livewire.meetings.recording-panel', [
            'recordings' => $recordings,
            'audioMs' => $job instanceof AiJob ? $this->audioMs($job) : null,
            'processed' => $this->meeting->minutes()->exists(),
            'job' => $job,
            'canManage' => $canManage,
            'canProcess' => $canManage && $recordings->contains(fn (Recording $r): bool => $r->upload_status === UploadStatus::Ready && $r->purged_at === null),
            'polling' => $job instanceof AiJob && $this->needsPolling($job),
            'canDelete' => Gate::allows('deleteRecordings', $this->meeting),
            'canResume' => $canManage && $job instanceof AiJob && AiJobRetry::resumable($job),
            'visible' => $canManage || $recordings->isNotEmpty() || $job instanceof AiJob,
        ]);
    }

    private function latestJob(): ?AiJob
    {
        return $this->meeting->aiJobs()->latest('id')->first();
    }

    /** Total durasi rekaman yang diproses job (null bila belum diketahui). */
    private function audioMs(AiJob $job): ?int
    {
        $total = (int) $job->recordings()->sum('duration_ms');

        return $total > 0 ? $total : null;
    }

    private function needsPolling(AiJob $job): bool
    {
        return ! $job->status->isFinished()
            || ($job->status === AiJobStatus::Succeeded && $job->result_imported_at === null);
    }
}
