<?php

namespace App\Livewire\Signing;

use App\Domain\Notulensi\Exceptions\SigningNotAllowed;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Domain\Notulensi\Services\MinutePublishing;
use App\Domain\Notulensi\Services\MinuteSigning;
use App\Domain\Notulensi\Signing\SignatureImage;
use App\Enums\MinuteSection;
use App\Enums\MinuteStatus;
use App\Enums\SignerRole;
use App\Http\Controllers\MeetingDocumentController;
use App\Http\Controllers\SignatureImageController;
use App\Jobs\PublishMinute;
use App\Models\Meeting;
use App\Models\MinuteItem;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tanda tangan notula (UC-08, KF-14, ROLE_A_WEB.md A6.7): pratinjau versi
 * yang diajukan, daftar penanda tangan, dan kanvas (`signature_pad`, modul
 * `resources/js/signing/`). Pimpinan dapat menandatangani di perangkat
 * notulis setelah memasukkan kata sandinya, dan dapat meminta revisi; notulis
 * dapat menarik pengajuan.
 */
class SignMinute extends Component
{
    /** Percobaan kata sandi pimpinan per menit per notulis. */
    public const PASSWORD_ATTEMPTS = 5;

    public Meeting $meeting;

    /** Slot yang kanvasnya terbuka: nilai `SignerRole`. */
    #[Locked]
    public ?string $role = null;

    /** Kata sandi pimpinan sudah diperiksa untuk penandatanganan di perangkat ini. */
    #[Locked]
    public bool $chairVerified = false;

    public string $chairPassword = '';

    public bool $saveToProfile = false;

    public string $revisionNote = '';

    public function mount(Meeting $meeting): void
    {
        $this->meeting = $meeting;
    }

    public function open(string $role): void
    {
        $this->authorize('sign', $this->meeting);

        $signerRole = SignerRole::from($role);
        abort_unless($this->mayOpen($signerRole), 403);
        abort_if($this->meeting->currentMinute?->signatures()->where('role', $signerRole)->exists(), 403);

        $this->resetSlot();
        $this->role = $signerRole->value;
    }

    public function verifyChair(): void
    {
        $this->authorize('sign', $this->meeting);
        abort_unless($this->role === SignerRole::Pimpinan->value && $this->actsForChair(), 403);
        $this->resetValidation('chairPassword');

        $key = 'ttd-pimpinan:'.$this->meeting->id.':'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, self::PASSWORD_ATTEMPTS)) {
            $this->addError('chairPassword', 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.');

            return;
        }

        $chair = MinuteSigning::signerFor($this->meeting, SignerRole::Pimpinan);
        if ($chair === null || ! $chair->is_active || ! Hash::check($this->chairPassword, $chair->password)) {
            RateLimiter::hit($key, 60);
            $this->reset('chairPassword');
            $this->addError('chairPassword', 'Kata sandi pimpinan salah.');

            return;
        }

        RateLimiter::clear($key);
        $this->reset('chairPassword');
        $this->resetValidation('chairPassword');
        $this->chairVerified = true;
    }

    public function sign(string $dataUri, MinuteSigning $signing): void
    {
        $this->authorize('sign', $this->meeting);
        $role = $this->openRole();

        $this->attempt(function () use ($dataUri, $signing, $role): void {
            $this->store($signing, $role, SignatureImage::fromDataUri($dataUri), $this->saveToProfile);
        });
    }

    public function signWithSaved(MinuteSigning $signing): void
    {
        $this->authorize('sign', $this->meeting);
        $role = $this->openRole();

        $this->attempt(function () use ($signing, $role): void {
            $image = $signing->savedSignature($this->signer($role));
            if ($image === null) {
                throw new SigningNotAllowed('Tanda tangan tersimpan tidak ditemukan. Bubuhkan tanda tangan di kanvas.');
            }

            $this->store($signing, $role, $image, false);
        });
    }

    public function cancel(): void
    {
        $this->resetSlot();
    }

    public function requestRevision(MinuteSigning $signing): void
    {
        $this->authorize('requestRevision', $this->meeting);

        $this->revisionNote = trim($this->revisionNote);
        $this->validate(
            ['revisionNote' => ['required', 'string', 'max:'.MinuteSigning::MAX_NOTE]],
            attributes: ['revisionNote' => 'catatan revisi'],
        );

        $done = $this->attempt(fn () => $signing->requestRevision($this->meeting, $this->user(), $this->revisionNote));
        if ($done) {
            Flux::toast(variant: 'success', text: 'Permintaan revisi dikirim. Notula kembali ke notulis untuk disunting.');
            $this->redirectRoute('meetings.show', ['meeting' => $this->meeting], navigate: true);
        }
    }

    public function withdraw(MinuteSigning $signing): void
    {
        $this->authorize('withdrawSubmission', $this->meeting);

        if ($this->attempt(fn () => $signing->withdraw($this->meeting, $this->user()))) {
            Flux::toast(variant: 'success', text: 'Pengajuan ditarik. Penyuntingan berlanjut di versi kerja baru.');
            $this->redirectRoute('meetings.editor', ['meeting' => $this->meeting], navigate: true);
        }
    }

    /**
     * Mengantrekan ulang penerbitan PDF setelah penerbitan otomatis gagal (UC-09).
     */
    public function republish(MinuteSigning $signing): void
    {
        $this->authorize('publish', $this->meeting);

        $minute = $this->meeting->currentMinute()->first();
        abort_unless($minute !== null && $signing->isComplete($minute, $this->meeting), 403);

        activity()->performedOn($this->meeting)->causedBy($this->user())->event('minute_publish_requested')
            ->withProperties(['minute_id' => $minute->id, 'version' => $minute->version])
            ->log('Penerbitan PDF notula diminta ulang');
        PublishMinute::dispatch($minute->id);

        Flux::toast(variant: 'success', text: 'Penerbitan PDF diantrekan ulang.');
    }

    public function render(MinuteSigning $signing): View
    {
        $meeting = $this->meeting->load('currentMinute', 'secretary', 'chair');
        $minute = $meeting->currentMinute;
        $awaiting = $minute?->status === MinuteStatus::AwaitingSignature;
        $items = $awaiting ? $minute->items()->get() : collect();
        // Notula final juga memuat tanda tangannya untuk kartu dokumen terbit.
        $withSignatures = $awaiting || $minute?->status === MinuteStatus::Final;
        $signatures = $withSignatures ? $minute->signatures()->with('user:id,name,jabatan')->get()->keyBy(fn ($s) => $s->role->value) : collect();

        $signers = [];
        foreach (MinuteSigning::requiredRoles($meeting) as $role) {
            $signature = $signatures->get($role->value);
            $signers[] = [
                'role' => $role,
                'signer' => MinuteSigning::signerFor($meeting, $role),
                'signature' => $signature,
                'imageUrl' => $signature !== null ? SignatureImageController::urlFor($signature) : null,
                'canOpen' => $awaiting && $signature === null && $this->mayOpen($role),
            ];
        }

        $openRole = $this->role === null ? null : SignerRole::from($this->role);
        $openSigner = $openRole === null ? null : MinuteSigning::signerFor($meeting, $openRole);

        return view('livewire.signing.sign-minute', [
            'minute' => $minute,
            'awaiting' => $awaiting,
            'complete' => $awaiting && $signing->isComplete($minute, $meeting),
            'paragraphs' => $items->filter(fn (MinuteItem $item): bool => $item->section === MinuteSection::JalannyaRapat)->values(),
            'sections' => collect(MinuteSection::cases())
                ->reject(fn (MinuteSection $section): bool => $section === MinuteSection::JalannyaRapat)
                ->map(fn (MinuteSection $section): array => ['section' => $section, 'items' => $items->filter(fn (MinuteItem $item): bool => $item->section === $section)->values()])
                ->filter(fn (array $group): bool => $group['items']->isNotEmpty())
                ->values(),
            'speakers' => SpeakerNames::fromSpeakers($meeting->speakers),
            'signers' => $signers,
            'openRole' => $openRole,
            'openSigner' => $openSigner,
            'needsChairPassword' => $openRole === SignerRole::Pimpinan && $this->actsForChair() && ! $this->chairVerified,
            'hasSavedSignature' => $openSigner !== null && $openSigner->signature_path !== null,
            // Pratinjau hanya untuk pemiliknya sendiri, bukan saat pimpinan di perangkat notulis.
            'savedSignatureUrl' => $openSigner !== null && $openSigner->signature_path !== null && $openSigner->is($this->user())
                ? SignatureImageController::profileUrl()
                : null,
            'canRequestRevision' => Gate::allows('requestRevision', $meeting),
            'canWithdraw' => Gate::allows('withdrawSubmission', $meeting),
            'document' => $document = MeetingDocumentController::documentFor($meeting),
            'documentUrl' => $document !== null ? MeetingDocumentController::urlFor($meeting) : null,
            'publishFailure' => MinutePublishing::lastFailure($meeting),
            'canRepublish' => Gate::allows('publish', $meeting),
        ])->title('Tanda Tangan Notula');
    }

    private function store(MinuteSigning $signing, SignerRole $role, SignatureImage $image, bool $saveToProfile): void
    {
        if ($role === SignerRole::Pimpinan && $this->actsForChair() && ! $this->chairVerified) {
            throw new SigningNotAllowed('Masukkan kata sandi pimpinan terlebih dahulu.');
        }

        $signing->sign(
            $this->meeting,
            $role,
            $this->signer($role),
            $image,
            $this->user(),
            request()->ip(),
            request()->userAgent(),
            $saveToProfile,
        );

        $this->resetSlot();
        Flux::toast(variant: 'success', text: 'Tanda tangan '.$role->label().' tersimpan.');
    }

    /**
     * Pengguna boleh membuka slot ini: penanda tangannya sendiri, atau notulis
     * untuk pimpinan yang hadir di perangkatnya.
     */
    private function mayOpen(SignerRole $role): bool
    {
        if (! Gate::allows('sign', $this->meeting) || ! in_array($role, MinuteSigning::requiredRoles($this->meeting), true)) {
            return false;
        }

        return match ($role) {
            SignerRole::Notulis => $this->meeting->secretary()->is($this->user()),
            SignerRole::Pimpinan => $this->meeting->chair_user_id !== null
                && ($this->meeting->chair()->is($this->user()) || $this->actsForChair()),
        };
    }

    /**
     * Notulis yang menjadi perantara tanda tangan pimpinan di perangkatnya.
     */
    private function actsForChair(): bool
    {
        $user = $this->user();

        return $this->meeting->secretary()->is($user) && ! $this->meeting->chair()->is($user);
    }

    private function openRole(): SignerRole
    {
        abort_if($this->role === null, 404);
        $role = SignerRole::from($this->role);
        abort_unless($this->mayOpen($role), 403);

        return $role;
    }

    private function signer(SignerRole $role): User
    {
        $signer = MinuteSigning::signerFor($this->meeting, $role);
        abort_if($signer === null, 404);

        return $signer;
    }

    private function resetSlot(): void
    {
        $this->reset('role', 'chairVerified', 'chairPassword', 'saveToProfile');
        $this->resetValidation();
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return bool false bila langkah ditolak (pesan tampil sebagai toast)
     */
    private function attempt(callable $change): bool
    {
        try {
            $change();

            return true;
        } catch (SigningNotAllowed $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return false;
        }
    }
}
