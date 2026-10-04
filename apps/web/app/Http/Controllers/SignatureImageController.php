<?php

namespace App\Http\Controllers;

use App\Domain\Notulensi\Services\MinuteSigning;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gambar tanda tangan di disk privat, hanya lewat signed URL 15 menit
 * (KNF-04) dan untuk pengguna yang boleh melihat rapatnya.
 */
class SignatureImageController extends Controller
{
    public const TTL_MINUTES = 15;

    public static function urlFor(Signature $signature): string
    {
        return URL::temporarySignedRoute('signatures.image', now()->addMinutes(self::TTL_MINUTES), ['ttd' => $signature->id]);
    }

    public static function profileUrl(): string
    {
        return URL::temporarySignedRoute('signatures.profile', now()->addMinutes(self::TTL_MINUTES));
    }

    public function show(Signature $ttd): StreamedResponse
    {
        Gate::authorize('view', $ttd->minute->meeting);

        return $this->image($ttd->image_path);
    }

    /**
     * Tanda tangan tersimpan milik pengguna yang sedang masuk.
     */
    public function profile(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->signature_path !== null, 404);

        return $this->image($user->signature_path);
    }

    private function image(string $path): StreamedResponse
    {
        $disk = Storage::disk(MinuteSigning::DISK);
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, null, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
