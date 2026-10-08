<?php

namespace Tests\Support;

use App\Domain\Notulensi\Events\MinuteSignaturesCompleted;
use App\Domain\Notulensi\Services\MinutePublishing;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Domain\Notulensi\Services\MinuteSigning;
use App\Domain\Notulensi\Signing\SignatureImage;
use App\Models\Meeting;
use Illuminate\Support\Facades\Event;

/**
 * Rapat fixture yang sudah ditandatangani lengkap atau sudah terbit. Tes
 * memakai `Storage::fake('local')` agar gambar tanda tangan dan PDF tidak
 * menyentuh disk asli.
 */
trait CreatesPublishedMeeting
{
    use CreatesImportedMeeting;

    /**
     * Rapat fixture yang diajukan dan ditandatangani lengkap, tanpa diterbitkan.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function signedMeeting(array $attributes = []): Meeting
    {
        $meeting = $this->importedMeeting($attributes);
        app(MinuteReview::class)->confirmAll($meeting->currentMinute, $meeting->secretary);

        return $this->submitAndSign($meeting);
    }

    /**
     * Mengajukan versi kerja lalu ditandatangani semua penanda tangan, tanpa
     * memicu penerbitan.
     */
    protected function submitAndSign(Meeting $meeting): Meeting
    {
        Event::fakeFor(function () use ($meeting): void {
            $signing = app(MinuteSigning::class);
            $signing->submit($meeting, $meeting->secretary);

            foreach (MinuteSigning::requiredRoles($meeting) as $role) {
                $signer = MinuteSigning::signerFor($meeting, $role);
                $signing->sign($meeting, $role, $signer, SignatureImage::fromDataUri(SignaturePng::dataUri()), $signer);
            }
        }, [MinuteSignaturesCompleted::class]);

        return $meeting->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function publishedMeeting(array $attributes = []): Meeting
    {
        $meeting = $this->signedMeeting($attributes);
        app(MinutePublishing::class)->publish($meeting->currentMinute);

        return $meeting->refresh();
    }
}
