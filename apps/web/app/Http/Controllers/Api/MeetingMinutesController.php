<?php

namespace App\Http\Controllers\Api;

use App\Domain\Notulensi\Formatters\SigapMinutesPayload;
use App\Domain\Notulensi\Services\MinuteReview;
use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * API baca-saja KF-17: `GET /api/v1/meetings/{id}/minutes`.
 *
 * Mengembalikan versi yang terakhir terbit bila ada (dokumen resmi, juga saat
 * revisinya sedang disunting). Bila belum pernah terbit, mengembalikan notula
 * aktif selama tidak ada bagian bertanda yang belum dikonfirmasi; aturan ini
 * sama dengan kunci Salin Teks (KF-11, KF-24). Setiap akses dicatat (KNF-08).
 */
class MeetingMinutesController extends Controller
{
    public function __invoke(Request $request, Meeting $meeting, MinuteReview $review): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($user->is_active, 403, 'Akun pemilik token dinonaktifkan.');
        abort_unless(Gate::forUser($user)->allows('view', $meeting), 403, 'Token ini tidak berhak membaca rapat tersebut.');

        $document = $meeting->publishedDocuments()->with('minute')->latest('published_at')->latest('id')->first();
        $minute = $document->minute ?? $meeting->currentMinute;

        if ($minute === null) {
            return response()->json(['message' => 'Notula rapat ini belum tersedia.'], 404);
        }
        if ($document === null && $review->sigapText($minute) === null) {
            return response()->json(['message' => 'Notula masih memiliki bagian bertanda yang belum dikonfirmasi notulis.'], 409);
        }

        activity()
            ->performedOn($meeting)
            ->causedBy($user)
            ->event('api_minutes_read')
            ->withProperties([
                // TransientToken (sesi web) tidak punya id.
                'token_id' => data_get($user->currentAccessToken(), 'id'),
                'minute_id' => $minute->id,
                'version' => $minute->version,
                'ip' => $request->ip(),
            ])
            ->log('Notula dibaca lewat API');

        return response()->json(SigapMinutesPayload::build($meeting, $minute, $document));
    }
}
