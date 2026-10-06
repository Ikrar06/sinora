<?php

namespace Tests\Feature\Signing;

use App\Domain\Notulensi\Events\MinuteSignaturesCompleted;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Enums\MeetingStatus;
use App\Enums\MinuteStatus;
use App\Enums\SignerRole;
use App\Enums\UserRole;
use App\Http\Controllers\SignatureImageController;
use App\Livewire\Editor\NarrativeEditor;
use App\Livewire\Editor\SpeakerMapping;
use App\Livewire\Signing\SignMinute;
use App\Models\Meeting;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesImportedMeeting;
use Tests\Support\SignaturePng;
use Tests\TestCase;

/**
 * Tanda tangan notula (UC-08, KF-14, A6.7): ajukan dari editor, notulis dan
 * pimpinan menandatangani (termasuk di perangkat notulis dengan kata sandi),
 * tanda tangan tersimpan, minta revisi, tarik pengajuan, dan gambar lewat
 * signed URL (KNF-04).
 */
class SignMinuteTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        // Penerbitan PDF setelah tanda tangan lengkap diuji di PublishMinuteTest.
        Queue::fake();
    }

    public function test_submit_is_blocked_while_flagged_parts_remain(): void
    {
        $meeting = $this->importedMeeting();

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertDontSee('wire:click="submitForSignature"', escape: false);

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('submitForSignature')
            ->assertDispatched('toast-show')
            ->assertNoRedirect();

        $this->assertSame(MinuteStatus::Draft, $meeting->refresh()->currentMinute->status);
    }

    public function test_submit_freezes_the_working_copy_and_locks_editing(): void
    {
        $meeting = $this->readyMeeting();
        $minute = $meeting->currentMinute;

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('submitForSignature')
            ->assertRedirect(route('meetings.sign', $meeting));

        $minute->refresh();
        $meeting->refresh();
        $this->assertSame(MinuteStatus::AwaitingSignature, $minute->status);
        $this->assertNotNull($minute->saved_at);
        $this->assertSame('Diajukan untuk tanda tangan', $minute->revision_note);
        $this->assertSame(MeetingStatus::AwaitingSignature, $meeting->status);
        $this->assertSame($minute->id, $meeting->current_minute_id);

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee('Notula menunggu tanda tangan')
            ->assertDontSee('Simpan versi');

        Livewire::actingAs($meeting->secretary)->test(SpeakerMapping::class, ['meeting' => $meeting])
            ->call('useSuggestion', $meeting->speakers()->where('label', 'SPK_1')->sole()->id)
            ->assertForbidden();

        $this->assertSame('minute_submitted_for_signature', Activity::query()->latest('id')->value('event'));
    }

    public function test_submit_requires_a_chair_account_when_the_chair_must_sign(): void
    {
        $meeting = $this->readyMeeting(['require_chair_signature' => true, 'chair_user_id' => null]);

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('submitForSignature')
            ->assertDispatched('toast-show')
            ->assertNoRedirect();

        $this->assertSame(MinuteStatus::Draft, $meeting->refresh()->currentMinute->status);
    }

    public function test_secretary_signs_and_the_minute_is_complete_without_chair(): void
    {
        Event::fake([MinuteSignaturesCompleted::class]);
        $meeting = $this->submittedMeeting();

        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->assertSee('Notulis Kegiatan,')
            ->call('open', 'notulis')
            ->assertSee('Kanvas tanda tangan')
            ->call('sign', SignaturePng::dataUri())
            ->assertSet('role', null)
            ->assertSee('Tanda tangan lengkap');

        $signature = Signature::query()->sole();
        $this->assertSame(SignerRole::Notulis, $signature->role);
        $this->assertSame($meeting->secretary_user_id, $signature->user_id);
        $this->assertSame($meeting->current_minute_id, $signature->minute_id);
        $this->assertNotNull($signature->ip);
        Storage::disk('local')->assertExists($signature->image_path);
        $this->assertStringStartsWith('signatures/'.$meeting->id.'/notulis-', $signature->image_path);

        Event::assertDispatched(MinuteSignaturesCompleted::class, fn (MinuteSignaturesCompleted $e): bool => $e->minute->is($signature->minute));
        $this->assertSame(['minute_signed', 'minute_signatures_completed'], Activity::query()->whereIn('event', ['minute_signed', 'minute_signatures_completed'])->orderBy('id')->pluck('event')->all());

        // Tanda tangan kedua untuk peran yang sama ditolak.
        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->call('open', 'notulis')
            ->assertForbidden();
    }

    public function test_chair_signs_on_their_own_account_and_completes_the_minute(): void
    {
        Event::fake([MinuteSignaturesCompleted::class]);
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = $this->submittedMeeting(['require_chair_signature' => true, 'chair_user_id' => $chair->id]);

        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->call('open', 'notulis')
            ->call('sign', SignaturePng::dataUri())
            ->assertDontSee('Tanda tangan lengkap');
        Event::assertNotDispatched(MinuteSignaturesCompleted::class);

        Livewire::actingAs($chair)->test(SignMinute::class, ['meeting' => $meeting])
            ->assertSee('Kirim permintaan revisi')
            ->call('open', 'pimpinan')
            ->assertDontSee('Kata sandi pimpinan')
            ->call('sign', SignaturePng::dataUri())
            ->assertSee('Tanda tangan lengkap');

        $this->assertSame($chair->id, Signature::query()->where('role', 'pimpinan')->value('user_id'));
        Event::assertDispatchedTimes(MinuteSignaturesCompleted::class, 1);
    }

    public function test_chair_signs_on_the_secretary_device_after_their_password(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create(['password' => Hash::make('rahasia-pimpinan')]);
        $meeting = $this->submittedMeeting(['require_chair_signature' => true, 'chair_user_id' => $chair->id]);

        $component = Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->assertSee('Pimpinan menandatangani di perangkat ini')
            ->call('open', 'pimpinan')
            ->assertSee('Kata sandi pimpinan')
            ->assertDontSee('Kanvas tanda tangan');

        // Tanpa kata sandi, tanda tangan pimpinan ditolak.
        $component->call('sign', SignaturePng::dataUri())->assertDispatched('toast-show');
        $this->assertSame(0, Signature::query()->count());

        $component->set('chairPassword', 'salah')->call('verifyChair')
            ->assertHasErrors(['chairPassword'])
            ->assertSee('Kata sandi pimpinan salah.')
            ->assertSet('chairVerified', false);

        $component->set('chairPassword', 'rahasia-pimpinan')->call('verifyChair')
            ->assertHasNoErrors()
            ->assertSet('chairVerified', true)
            ->assertSet('chairPassword', '')
            ->assertSee('Kanvas tanda tangan')
            ->call('sign', SignaturePng::dataUri());

        $signature = Signature::query()->sole();
        $this->assertSame(SignerRole::Pimpinan, $signature->role);
        $this->assertSame($chair->id, $signature->user_id);

        $log = Activity::query()->where('event', 'minute_signed')->sole();
        $this->assertSame($meeting->secretary_user_id, $log->causer_id);
        $this->assertSame($meeting->secretary_user_id, $log->getExtraProperty('on_device_of'));
    }

    public function test_chair_password_attempts_are_limited(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create(['password' => Hash::make('rahasia-pimpinan')]);
        $meeting = $this->submittedMeeting(['require_chair_signature' => true, 'chair_user_id' => $chair->id]);

        $component = Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->call('open', 'pimpinan');

        foreach (range(1, SignMinute::PASSWORD_ATTEMPTS) as $attempt) {
            $component->set('chairPassword', 'salah-'.$attempt)->call('verifyChair');
        }

        $component->set('chairPassword', 'rahasia-pimpinan')->call('verifyChair')
            ->assertSee('Terlalu banyak percobaan')
            ->assertSet('chairVerified', false);
    }

    public function test_people_who_are_not_signers_cannot_sign(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create();
        $meeting = $this->submittedMeeting(['chair_user_id' => $chair->id]);

        // Pimpinan yang tidak diwajibkan menandatangani tidak bisa membuka slot.
        Livewire::actingAs($chair)->test(SignMinute::class, ['meeting' => $meeting])
            ->assertDontSee('Kirim permintaan revisi')
            ->call('open', 'notulis')
            ->assertForbidden();
        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->call('open', 'pimpinan')
            ->assertForbidden();

        $this->actingAs(User::factory()->create())->get(route('meetings.sign', $meeting))->assertForbidden();
        $this->assertSame(0, Signature::query()->count());
    }

    public function test_invalid_images_are_rejected(): void
    {
        $meeting = $this->submittedMeeting();

        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->call('open', 'notulis')
            ->call('sign', 'data:image/svg+xml;base64,'.base64_encode('<svg/>'))
            ->assertDispatched('toast-show')
            ->assertSet('role', 'notulis');

        $this->assertSame(0, Signature::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_signature_can_be_saved_to_the_profile_and_reused(): void
    {
        $first = $this->submittedMeeting();
        $secretary = $first->secretary;

        Livewire::actingAs($secretary)->test(SignMinute::class, ['meeting' => $first])
            ->call('open', 'notulis')
            ->assertDontSee('Pakai tanda tangan tersimpan')
            ->set('saveToProfile', true)
            ->call('sign', SignaturePng::dataUri());

        $path = $secretary->refresh()->signature_path;
        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);

        $second = $this->submittedMeeting(['secretary_user_id' => $secretary->id]);
        Livewire::actingAs($secretary)->test(SignMinute::class, ['meeting' => $second])
            ->call('open', 'notulis')
            ->assertSee('Pakai tanda tangan tersimpan')
            ->assertSee('alt="Tanda tangan tersimpan"', escape: false)
            ->call('signWithSaved')
            ->assertSee('Tanda tangan lengkap');

        $reused = $second->currentMinute->signatures()->sole();
        $this->assertSame(SignaturePng::bytes(), Storage::disk('local')->get($reused->image_path));
        // Berkas profil terpisah dari berkas tanda tangan notula.
        $this->assertNotSame($path, $reused->image_path);

        // Gambar profil hanya lewat signed URL, untuk pemiliknya sendiri.
        $this->actingAs($secretary)->get(SignatureImageController::profileUrl())->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($secretary)->get(route('signatures.profile'))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(SignatureImageController::profileUrl())->assertNotFound();
    }

    public function test_chair_requests_revision_and_signatures_are_cancelled(): void
    {
        $chair = User::factory()->role(UserRole::Pimpinan)->create(['name' => 'Rina Kabid']);
        $meeting = $this->submittedMeeting(['require_chair_signature' => true, 'chair_user_id' => $chair->id]);
        $submitted = $meeting->currentMinute;

        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->call('open', 'notulis')
            ->call('sign', SignaturePng::dataUri());
        $path = Signature::query()->sole()->image_path;

        Livewire::actingAs($chair)->test(SignMinute::class, ['meeting' => $meeting])
            ->set('revisionNote', '   ')
            ->call('requestRevision')
            ->assertHasErrors(['revisionNote' => 'required'])
            ->set('revisionNote', 'Perbaiki angka berkas di paragraf 4.')
            ->call('requestRevision')
            ->assertRedirect(route('meetings.show', $meeting));

        $meeting->refresh();
        $submitted->refresh();
        $this->assertSame(0, Signature::query()->count());
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(MinuteStatus::Draft, $submitted->status);
        $this->assertNotNull($submitted->saved_at);
        $this->assertSame(MeetingStatus::DraftReady, $meeting->status);
        $this->assertSame($submitted->version + 1, $meeting->currentMinute->version);
        $this->assertTrue($meeting->currentMinute->isEditable());

        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertSee('Revisi diminta oleh Rina Kabid')
            ->assertSee('Perbaiki angka berkas di paragraf 4.');
    }

    public function test_secretary_withdraws_the_submission(): void
    {
        $meeting = $this->submittedMeeting();

        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->assertSee('Tarik pengajuan')
            ->assertDontSee('Kirim permintaan revisi')
            ->call('withdraw')
            ->assertRedirect(route('meetings.editor', $meeting));

        $meeting->refresh();
        $this->assertTrue($meeting->currentMinute->isEditable());
        $this->assertSame(MeetingStatus::DraftReady, $meeting->status);
        $this->assertSame('minute_submission_withdrawn', Activity::query()->latest('id')->value('event'));

        // Tanpa catatan revisi, editor tidak menampilkan permintaan revisi.
        $this->actingAs($meeting->secretary)->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->assertDontSee('Revisi diminta');
    }

    public function test_signature_images_are_only_served_through_a_fresh_signed_url_to_viewers(): void
    {
        $meeting = $this->submittedMeeting();
        Livewire::actingAs($meeting->secretary)->test(SignMinute::class, ['meeting' => $meeting])
            ->call('open', 'notulis')
            ->call('sign', SignaturePng::dataUri());
        $signature = Signature::query()->sole();
        $url = SignatureImageController::urlFor($signature);

        $this->actingAs($meeting->secretary)->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->actingAs($meeting->secretary)->get(route('signatures.image', ['ttd' => $signature->id]))->assertForbidden();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();

        $this->travel(SignatureImageController::TTL_MINUTES + 1)->minutes();
        $this->actingAs($meeting->secretary)->get($url)->assertForbidden();
    }

    /**
     * Rapat hasil impor fixture dengan semua bagian bertanda sudah dikonfirmasi.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function readyMeeting(array $attributes = []): Meeting
    {
        $meeting = $this->importedMeeting($attributes);
        app(MinuteReview::class)->confirmAll($meeting->currentMinute, $meeting->secretary);

        return $meeting->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function submittedMeeting(array $attributes = []): Meeting
    {
        $meeting = $this->readyMeeting($attributes);

        Livewire::actingAs($meeting->secretary)->test(NarrativeEditor::class, ['meeting' => $meeting])
            ->call('submitForSignature');

        return $meeting->refresh();
    }
}
