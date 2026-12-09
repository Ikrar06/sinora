<?php

namespace App\Livewire\Admin;

use App\Models\Meeting;
use App\Support\ApiDocumentation;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Dokumentasi API di dalam aplikasi (KF-17): cara memakai API baca-saja notula
 * dengan alamat SINORA ini. Isi endpoint, kolom, dan kode status dibaca dari
 * anotasi controller lewat `ApiDocumentation`, sama dengan `docs/api/`.
 */
class ApiDocs extends Component
{
    public function render(ApiDocumentation $docs): View
    {
        // Contoh perintah memakai rapat sungguhan bila ada (utamakan yang sudah terbit) agar bisa langsung dicoba.
        $meetingId = Meeting::query()->whereHas('publishedDocuments')->latest('date')->value('id')
            ?? Meeting::query()->latest('date')->value('id')
            ?? $docs->exampleMeetingId();

        $baseUrl = rtrim(url('/'), '/');

        return view('livewire.admin.api-docs', [
            'docs' => $docs,
            'baseUrl' => $baseUrl,
            'meetingId' => $meetingId,
            'endpoint' => $baseUrl.str_replace('{meeting_id}', (string) $meetingId, ApiDocumentation::PATH),
            'responses' => $docs->responses(),
            'fields' => $docs->fields(),
        ])->title('Dokumentasi API');
    }
}
