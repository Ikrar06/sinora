<?php

use App\Http\Controllers\Dev\PdfPreviewController;
use App\Http\Controllers\MeetingDocumentController;
use App\Http\Controllers\QuickMeetingController;
use App\Http\Controllers\SignatureImageController;
use App\Livewire\Dashboard\MeetingList;
use App\Livewire\Editor\NarrativeEditor;
use App\Livewire\Editor\SpeakerMapping;
use App\Livewire\Editor\VersionCompare;
use App\Livewire\Meetings\MeetingForm;
use App\Livewire\Meetings\MeetingShow;
use App\Livewire\Notifications\NotificationIndex;
use App\Livewire\Signing\SignMinute;
use App\Models\Meeting;
use Illuminate\Support\Facades\Route;

// Aplikasi internal tanpa halaman sambutan: tamu diarahkan ke login oleh middleware auth.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::livewire('dashboard', MeetingList::class)->name('dashboard');

    // Rapat (A5, UC-02). Akses per peran lewat MeetingPolicy (KNF-03).
    Route::livewire('meetings/create', MeetingForm::class)->name('meetings.create')
        ->can('create', Meeting::class);
    // Rekam Sekarang: rapat mendadak tanpa formulir; data dilengkapi kemudian.
    Route::post('meetings/rekam-sekarang', QuickMeetingController::class)->name('meetings.quick')
        ->can('create', Meeting::class)->middleware('throttle:10,1');
    Route::livewire('meetings/{meeting}', MeetingShow::class)->name('meetings.show')
        ->whereUlid('meeting')->can('view', 'meeting');
    Route::livewire('meetings/{meeting}/edit', MeetingForm::class)->name('meetings.edit')
        ->whereUlid('meeting')->can('update', 'meeting');

    // Pemberitahuan pemrosesan AI (A6.3).
    Route::livewire('pemberitahuan', NotificationIndex::class)->name('notifications');

    // Editor notula (A6.4, UC-07). Pimpinan membaca saja; aksi dicek lewat MeetingPolicy::editMinute.
    Route::livewire('meetings/{meeting}/editor', NarrativeEditor::class)->name('meetings.editor')
        ->whereUlid('meeting')->can('view', 'meeting');

    // Bandingkan dan pulihkan versi (KF-12). Pulihkan dicek lewat MeetingPolicy::editMinute.
    Route::livewire('meetings/{meeting}/versi', VersionCompare::class)->name('meetings.versions')
        ->whereUlid('meeting')->can('view', 'meeting');

    // Pemetaan pembicara (A6.6, UC-06). Aksi dicek lewat MeetingPolicy::editMinute.
    Route::livewire('meetings/{meeting}/speakers', SpeakerMapping::class)->name('meetings.speakers')
        ->whereUlid('meeting')->can('view', 'meeting');

    // Tanda tangan (A6.7, UC-08). Aksi dicek lewat MeetingPolicy::sign, requestRevision, withdrawSubmission.
    Route::livewire('meetings/{meeting}/sign', SignMinute::class)->name('meetings.sign')
        ->whereUlid('meeting')->can('view', 'meeting');

    // Unduh PDF notula final (A6.8, UC-09), hanya lewat signed URL 15 menit (KNF-04).
    // Tanpa {dokumen}: dokumen terbit terakhir; dengan {dokumen}: dokumen versi sebelum revisi (KNF-06).
    Route::get('meetings/{meeting}/document/{dokumen?}', MeetingDocumentController::class)->name('meetings.document')
        ->whereUlid('meeting')->whereNumber('dokumen')->middleware('signed');

    // Gambar tanda tangan hanya lewat signed URL 15 menit (KNF-04).
    Route::get('signatures/{ttd}', [SignatureImageController::class, 'show'])->name('signatures.image')
        ->middleware('signed')->whereNumber('ttd');
    Route::get('profile/signature', [SignatureImageController::class, 'profile'])->name('signatures.profile')
        ->middleware('signed');
});

// Pratinjau templat PDF dari fixture kontrak, hanya untuk pengembangan lokal (A7 M0).
if (app()->environment('local')) {
    Route::get('dev/pdf-preview', PdfPreviewController::class)->middleware('auth')->name('dev.pdf-preview');
}

require __DIR__.'/settings.php';
