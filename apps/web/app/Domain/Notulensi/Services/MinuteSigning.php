<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Events\MinuteSignaturesCompleted;
use App\Domain\Notulensi\Exceptions\SigningNotAllowed;
use App\Domain\Notulensi\Signing\SignatureImage;
use App\Enums\MeetingStatus;
use App\Enums\MinuteStatus;
use App\Enums\SignerRole;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\Signature;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * Tanda tangan notula (UC-08, KF-14, ROLE_A_WEB.md A6.7). Notulis mengajukan
 * versi kerja yang sudah bersih dari bagian bertanda (KNF-21); versi itu
 * dibekukan dan menunggu tanda tangan notulis (wajib) dan pimpinan (bila
 * `require_chair_signature`). Pimpinan dapat meminta revisi, dan notulis dapat
 * menarik pengajuan; keduanya membatalkan tanda tangan versi itu dan membuka
 * versi kerja baru. Setelah lengkap, `MinuteSignaturesCompleted` dikirim untuk
 * penerbitan PDF (KF-15). Hak akses diperiksa pemanggil lewat `MeetingPolicy`.
 */
final class MinuteSigning
{
    public const DISK = 'local';

    public const SUBMIT_NOTE = 'Diajukan untuk tanda tangan';

    public const MAX_NOTE = 2000;

    public function __construct(
        private readonly MinuteVersions $versions,
        private readonly MinuteReview $review,
    ) {}

    /**
     * Penanda tangan rapat ini, berurutan seperti di notula.
     *
     * @return list<SignerRole>
     */
    public static function requiredRoles(Meeting $meeting): array
    {
        return $meeting->require_chair_signature
            ? [SignerRole::Notulis, SignerRole::Pimpinan]
            : [SignerRole::Notulis];
    }

    /**
     * Akun yang berhak menandatangani sebagai `$role`; null bila pimpinan belum
     * punya akun SINORA.
     */
    public static function signerFor(Meeting $meeting, SignerRole $role): ?User
    {
        return match ($role) {
            SignerRole::Notulis => $meeting->secretary,
            SignerRole::Pimpinan => $meeting->chair,
        };
    }

    /**
     * @throws SigningNotAllowed
     */
    public function submit(Meeting $meeting, User $by): Minute
    {
        $minute = DB::transaction(function () use ($meeting, $by): Minute {
            $locked = Meeting::query()->lockForUpdate()->findOrFail($meeting->getKey());
            $working = $locked->currentMinute()->first();

            if ($working === null || ! $working->isEditable()) {
                throw new SigningNotAllowed('Notula ini sudah diajukan atau tidak sedang dalam penyuntingan. Muat ulang halaman.');
            }
            if (($missing = $locked->missingDetails()) !== []) {
                throw new SigningNotAllowed('Data rapat belum lengkap: '.implode(' dan ', $missing).' belum diisi. Lengkapi lewat Ubah Data Rapat sebelum mengajukan tanda tangan.');
            }
            if (($count = $this->review->unresolvedCount($working)) > 0) {
                throw new SigningNotAllowed("{$count} bagian belum dikonfirmasi. Konfirmasi atau hapus bagian bertanda sebelum mengajukan tanda tangan.");
            }
            foreach (self::requiredRoles($locked) as $role) {
                $signer = self::signerFor($locked, $role);
                if ($signer === null || ! $signer->is_active) {
                    throw new SigningNotAllowed($role === SignerRole::Pimpinan
                        ? 'Pimpinan rapat belum ditautkan ke akun SINORA yang aktif. Pilih akun pimpinan lewat Ubah Data Rapat, atau matikan tanda tangan pimpinan.'
                        : 'Akun notulis rapat ini tidak aktif. Hubungi admin.');
                }
            }

            $working->update([
                'status' => MinuteStatus::AwaitingSignature,
                'saved_at' => now(),
                'created_by' => $by->id,
                'revision_note' => self::SUBMIT_NOTE,
            ]);
            $locked->update(['status' => MeetingStatus::AwaitingSignature]);

            activity()->performedOn($locked)->causedBy($by)->event('minute_submitted_for_signature')
                ->withProperties(['minute_id' => $working->id, 'version' => $working->version, 'signers' => array_map(fn (SignerRole $r): string => $r->value, self::requiredRoles($locked))])
                ->log('Notula diajukan untuk tanda tangan');

            return $working;
        });

        $meeting->refresh();

        return $minute;
    }

    /**
     * Menyimpan tanda tangan `$signer` sebagai `$role`. `$actor` adalah
     * pengguna yang sedang masuk: sama dengan `$signer`, atau notulis bila
     * pimpinan menandatangani di perangkat notulis setelah kata sandinya
     * diperiksa pemanggil.
     *
     * @throws SigningNotAllowed
     */
    public function sign(
        Meeting $meeting,
        SignerRole $role,
        User $signer,
        SignatureImage $image,
        User $actor,
        ?string $ip = null,
        ?string $userAgent = null,
        bool $saveToProfile = false,
    ): Signature {
        $path = 'signatures/'.$meeting->id.'/'.$role->value.'-'.Str::lower((string) Str::ulid()).'.png';
        Storage::disk(self::DISK)->put($path, $image->bytes);

        try {
            [$signature, $complete] = DB::transaction(function () use ($meeting, $role, $signer, $actor, $path, $ip, $userAgent): array {
                $locked = Meeting::query()->lockForUpdate()->findOrFail($meeting->getKey());
                $minute = $this->awaitingMinute($locked);

                if (! in_array($role, self::requiredRoles($locked), true)) {
                    throw new SigningNotAllowed('Rapat ini tidak memerlukan tanda tangan '.$role->label().'.');
                }
                if (! self::signerFor($locked, $role)?->is($signer)) {
                    throw new SigningNotAllowed('Anda bukan '.$role->label().' rapat ini.');
                }
                if (! $actor->is($signer) && ! ($role === SignerRole::Pimpinan && $locked->secretary()->is($actor))) {
                    throw new SigningNotAllowed('Tanda tangan hanya dapat dibubuhkan oleh penanda tangannya sendiri.');
                }
                if ($minute->signatures()->where('role', $role)->exists()) {
                    throw new SigningNotAllowed('Notula ini sudah ditandatangani sebagai '.$role->label().'.');
                }

                $signature = $minute->signatures()->create([
                    'user_id' => $signer->id,
                    'role' => $role,
                    'image_path' => $path,
                    'signed_at' => now(),
                    'ip' => $ip,
                    'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 1000, ''),
                ]);

                activity()->performedOn($locked)->causedBy($actor)->event('minute_signed')
                    ->withProperties(array_filter([
                        'minute_id' => $minute->id,
                        'version' => $minute->version,
                        'role' => $role->value,
                        'signer_id' => $signer->id,
                        // Pimpinan menandatangani di perangkat notulis (UC-08 alur alternatif).
                        'on_device_of' => $actor->is($signer) ? null : $actor->id,
                    ], fn (mixed $value): bool => $value !== null))
                    ->log('Notula ditandatangani sebagai '.$role->label());

                $complete = $this->isComplete($minute, $locked);
                if ($complete) {
                    activity()->performedOn($locked)->event('minute_signatures_completed')
                        ->withProperties(['minute_id' => $minute->id, 'version' => $minute->version])
                        ->log('Tanda tangan notula lengkap');
                }

                return [$signature, $complete];
            });
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete($path);

            throw $e;
        }

        if ($saveToProfile) {
            $this->saveToProfile($signer, $image);
        }
        if ($complete) {
            MinuteSignaturesCompleted::dispatch($signature->minute);
        }

        $meeting->refresh();

        return $signature;
    }

    public function isComplete(Minute $minute, ?Meeting $meeting = null): bool
    {
        $meeting ??= $minute->meeting;
        $signed = $minute->signatures()->pluck('role')->map(fn (SignerRole|string $role): string => $role instanceof SignerRole ? $role->value : $role)->all();

        foreach (self::requiredRoles($meeting) as $role) {
            if (! in_array($role->value, $signed, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tanda tangan tersimpan di profil pengguna, bila ada dan masih sah.
     */
    public function savedSignature(User $user): ?SignatureImage
    {
        $path = $user->signature_path;
        if ($path === null || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        try {
            return SignatureImage::fromBytes((string) Storage::disk(self::DISK)->get($path));
        } catch (SigningNotAllowed) {
            return null;
        }
    }

    public function saveToProfile(User $user, SignatureImage $image): void
    {
        $old = $user->signature_path;
        $path = 'signatures/profil/'.$user->id.'-'.Str::lower((string) Str::ulid()).'.png';

        Storage::disk(self::DISK)->put($path, $image->bytes);
        $user->forceFill(['signature_path' => $path])->save();

        if ($old !== null && $old !== $path) {
            Storage::disk(self::DISK)->delete($old);
        }

        activity()->performedOn($user)->causedBy($user)->event('profile_signature_saved')->log('Tanda tangan profil disimpan');
    }

    /**
     * Pimpinan meminta revisi dengan catatan (UC-08 alur alternatif).
     *
     * @throws SigningNotAllowed
     */
    public function requestRevision(Meeting $meeting, User $chair, string $note): Minute
    {
        return $this->returnToDraft($meeting, $chair, 'minute_revision_requested', 'Pimpinan meminta revisi notula', $note);
    }

    /**
     * Notulis menarik pengajuan sebelum notula final (tambahan atas SRS, untuk
     * rapat yang hanya ditandatangani notulis).
     *
     * @throws SigningNotAllowed
     */
    public function withdraw(Meeting $meeting, User $by): Minute
    {
        return $this->returnToDraft($meeting, $by, 'minute_submission_withdrawn', 'Pengajuan tanda tangan ditarik', null);
    }

    /**
     * Permintaan revisi terakhir untuk versi kerja yang sedang aktif, untuk
     * ditampilkan di editor.
     *
     * @return array{note: string, by: string, at: CarbonInterface}|null
     */
    public function pendingRevisionRequest(Meeting $meeting): ?array
    {
        $minute = $meeting->currentMinute;
        if ($minute === null || ! $minute->isEditable()) {
            return null;
        }

        $activity = Activity::query()
            ->where('subject_type', $meeting->getMorphClass())
            ->where('subject_id', $meeting->getKey())
            ->where('event', 'minute_revision_requested')
            ->latest('id')
            ->first();

        if ($activity === null || $activity->getExtraProperty('working_minute_id') !== $minute->id) {
            return null;
        }

        return [
            'note' => (string) $activity->getExtraProperty('note'),
            'by' => (string) ($activity->causer?->getAttribute('name') ?? 'Pimpinan'),
            'at' => $activity->created_at ?? now(),
        ];
    }

    /**
     * @throws SigningNotAllowed
     */
    private function returnToDraft(Meeting $meeting, User $by, string $event, string $description, ?string $note): Minute
    {
        $paths = [];

        $next = DB::transaction(function () use ($meeting, $by, $event, $description, $note, &$paths): Minute {
            $locked = Meeting::query()->lockForUpdate()->findOrFail($meeting->getKey());
            $minute = $this->awaitingMinute($locked);

            $paths = $minute->signatures()->pluck('image_path')->all();
            $minute->signatures()->delete();
            // Versi yang diajukan tetap beku sebagai riwayat; penyuntingan berlanjut di versi berikutnya.
            $minute->update(['status' => MinuteStatus::Draft]);
            $next = $this->versions->openWorkingCopy($minute, $by);
            $locked->update(['status' => MeetingStatus::DraftReady]);

            activity()->performedOn($locked)->causedBy($by)->event($event)
                ->withProperties(array_filter([
                    'minute_id' => $minute->id,
                    'version' => $minute->version,
                    'cancelled_signatures' => count($paths),
                    'working_minute_id' => $next->id,
                    'note' => $note,
                ], fn (mixed $value): bool => $value !== null))
                ->log($description);

            return $next;
        });

        Storage::disk(self::DISK)->delete($paths);
        $meeting->refresh();

        return $next;
    }

    /**
     * @throws SigningNotAllowed
     */
    private function awaitingMinute(Meeting $meeting): Minute
    {
        $minute = $meeting->currentMinute()->first();

        if ($minute === null || $minute->status !== MinuteStatus::AwaitingSignature) {
            throw new SigningNotAllowed('Notula ini tidak sedang menunggu tanda tangan. Muat ulang halaman.');
        }

        return $minute;
    }
}
