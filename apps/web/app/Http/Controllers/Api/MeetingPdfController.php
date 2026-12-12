<?php

namespace App\Http\Controllers\Api;

use App\Domain\Notulensi\Services\MinutePublishing;
use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * PDF notula bertanda tangan untuk sistem lain (KF-17). Hanya versi yang sudah terbit;
 * SHA-256 dan kode verifikasi dikirim di header agar penerima bisa memeriksa keutuhan berkas.
 */
class MeetingPdfController extends Controller
{
    /**
     * Unduh PDF notula
     *
     * Mengembalikan berkas PDF notula bertanda tangan versi terbit terakhir, atau versi tertentu dengan
     * `versi`. Header `X-Sinora-Sha256` berisi SHA-256 berkas, sama dengan yang tercatat di halaman
     * verifikasi; header `X-Sinora-Kode-Verifikasi` dan `X-Sinora-Versi` menyertainya.
     *
     * @group Notula
     *
     * @authenticated
     *
     * @urlParam meeting_id string required ID rapat (ULID, 26 karakter). Example: 01jb2v9k3m4n5p6q7r8s9t0vwx
     *
     * @queryParam versi integer Nomor versi terbit yang diminta; bawaan versi terbit terakhir. Example: 1
     *
     * @response 200 scenario="Berkas PDF (application/pdf)" {}
     * @response 401 scenario="Tanpa token atau token tidak dikenal" {"message":"Unauthenticated."}
     * @response 403 scenario="Akun pemilik token dinonaktifkan" {"message":"Akun pemilik token dinonaktifkan."}
     * @response 403 scenario="Token tidak berhak membaca rapat ini" {"message":"Token ini tidak berhak membaca rapat tersebut."}
     * @response 404 scenario="Notula belum terbit atau versi tidak ada" {"message":"Notula rapat ini belum terbit."}
     * @response 429 scenario="Melebihi 60 permintaan per menit" {"message":"Too Many Attempts."}
     */
    public function __invoke(Request $request, Meeting $meeting): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(Gate::forUser($user)->allows('view', $meeting), 403, 'Token ini tidak berhak membaca rapat tersebut.');
        $version = $request->validate(['versi' => ['nullable', 'integer', 'min:1']])['versi'] ?? null;

        $document = PublishedDocumentLookup::find($meeting, $version === null ? null : (int) $version);
        $disk = Storage::disk(MinutePublishing::DISK);
        if ($document === null || ! $disk->exists($document->pdf_path)) {
            return response()->json(['message' => $version === null
                ? 'Notula rapat ini belum terbit.'
                : "Versi {$version} notula rapat ini belum pernah terbit."], 404);
        }

        activity()
            ->performedOn($meeting)
            ->causedBy($user)
            ->event('api_document_downloaded')
            ->withProperties([
                'token_id' => data_get($user->currentAccessToken(), 'id'),
                'document_no' => $document->document_no,
                'version' => $document->minute->version,
                'ip' => $request->ip(),
            ])
            ->log('PDF notula diunduh lewat API');

        return $disk->download($document->pdf_path, 'Notula-'.$document->document_no.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Sinora-Sha256' => $document->sha256,
            'X-Sinora-Kode-Verifikasi' => (string) $document->verification_code,
            'X-Sinora-Versi' => (string) $document->minute->version,
            'X-Sinora-Nomor-Dokumen' => $document->document_no,
        ]);
    }
}
