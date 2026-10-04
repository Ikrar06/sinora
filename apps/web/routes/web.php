<?php

use App\Http\Controllers\Dev\PdfPreviewController;
use App\Livewire\Dashboard\MeetingList;
use App\Livewire\Editor\NarrativeEditor;
use App\Livewire\Editor\SpeakerMapping;
use App\Livewire\Meetings\MeetingForm;
use App\Livewire\Meetings\MeetingShow;
use App\Models\Meeting;
use Illuminate\Support\Facades\Route;

// Aplikasi internal tanpa halaman sambutan: tamu diarahkan ke login oleh middleware auth.
Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::livewire('dashboard', MeetingList::class)->name('dashboard');

    // Rapat (A5, UC-02). Akses per peran lewat MeetingPolicy (KNF-03).
    Route::livewire('meetings/create', MeetingForm::class)->name('meetings.create')
        ->can('create', Meeting::class);
    Route::livewire('meetings/{meeting}', MeetingShow::class)->name('meetings.show')
        ->whereUlid('meeting')->can('view', 'meeting');
    Route::livewire('meetings/{meeting}/edit', MeetingForm::class)->name('meetings.edit')
        ->whereUlid('meeting')->can('update', 'meeting');

    // Editor notula (A6.4, UC-07). Pimpinan membaca saja; aksi dicek lewat MeetingPolicy::editMinute.
    Route::livewire('meetings/{meeting}/editor', NarrativeEditor::class)->name('meetings.editor')
        ->whereUlid('meeting')->can('view', 'meeting');

    // Pemetaan pembicara (A6.6, UC-06). Aksi dicek lewat MeetingPolicy::editMinute.
    Route::livewire('meetings/{meeting}/speakers', SpeakerMapping::class)->name('meetings.speakers')
        ->whereUlid('meeting')->can('view', 'meeting');
});

// Pratinjau templat PDF dari fixture kontrak, hanya untuk pengembangan lokal (A7 M0).
if (app()->environment('local')) {
    Route::get('dev/pdf-preview', PdfPreviewController::class)->name('dev.pdf-preview');
}

require __DIR__.'/settings.php';
