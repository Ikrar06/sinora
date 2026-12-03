<?php

namespace App\Http\Controllers;

use App\Domain\Notulensi\Formatters\MeetingTimeFormatter;
use App\Models\PublishedDocument;
use App\Models\Signature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * Halaman verifikasi dokumen publik (UC-10, KF-16, C8). Tanpa login.
 * Hanya metadata yang ditampilkan; isi notula dan transkrip tidak pernah tampil.
 * PDF yang diperiksa di-hash di server lalu dibuang (tidak disimpan).
 */
class VerificationController extends Controller
{
    /** Batas unggah mengikuti shared hosting (upload_max_filesize 8M, IS-09). */
    public const MAX_KB = 8192;

    public function show(string $code): View|Response
    {
        $document = $this->find($code);

        if ($document === null) {
            return response()->view('verify.not-found', ['code' => $code], 404);
        }

        return view('verify.show', $this->details($document));
    }

    public function check(Request $request, string $code): RedirectResponse
    {
        $document = $this->find($code);
        if ($document === null) {
            return redirect()->route('verify.show', ['code' => $code]);
        }

        $request->validate(
            ['pdf' => ['required', 'file', 'mimetypes:application/pdf', 'max:'.self::MAX_KB]],
            [
                'pdf.required' => 'Pilih berkas PDF notula yang ingin diperiksa.',
                'pdf.file' => 'Berkas gagal diunggah. Coba lagi.',
                'pdf.mimetypes' => 'Berkas harus berupa PDF.',
                'pdf.max' => 'Ukuran PDF paling besar 8 MB.',
            ],
        );

        /** @var UploadedFile $file */
        $file = $request->file('pdf');
        $hash = hash_file('sha256', (string) $file->getRealPath());

        return redirect()
            ->route('verify.show', ['code' => $document->verification_code])
            ->with('hasil', is_string($hash) && hash_equals($document->sha256, $hash) ? 'cocok' : 'tidak_cocok');
    }

    private function find(string $code): ?PublishedDocument
    {
        $code = strtoupper(trim($code));
        if (preg_match('/^[A-Z0-9]{10}$/', $code) !== 1) {
            return null;
        }

        return PublishedDocument::query()->with(['meeting', 'minute.signatures.user'])->where('verification_code', $code)->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function details(PublishedDocument $document): array
    {
        $meeting = $document->meeting;

        $newer = PublishedDocument::query()
            ->where('meeting_id', $document->meeting_id)
            ->where('published_at', '>', $document->published_at)
            ->latest('published_at')
            ->first();

        return [
            'document' => $document,
            'acara' => $meeting->title,
            'tanggalRapat' => MeetingTimeFormatter::hariTanggal($meeting->date),
            'terbit' => MeetingTimeFormatter::stempel($document->published_at),
            'versi' => $document->minute->version,
            'penandaTangan' => $document->minute->signatures
                ->sortBy(fn (Signature $s): int => $s->role->value === 'notulis' ? 0 : 1)
                ->map(fn (Signature $s): array => [
                    'peran' => rtrim($s->role->documentLabel(), ','),
                    'nama' => $s->user->name,
                    'waktu' => MeetingTimeFormatter::stempel($s->signed_at),
                ])
                ->values()
                ->all(),
            'penggantiNo' => $newer?->document_no,
            'maxMb' => intdiv(self::MAX_KB, 1024),
        ];
    }
}
