<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Hapus rapat dari sistem lain (KF-17), misalnya saat undangan SIGAP dibatalkan. Hanya rapat
 * Dijadwalkan yang belum direkam; rapat yang sudah punya rekaman atau notula tidak bisa dihapus.
 */
class MeetingDestroyController extends Controller
{
    /**
     * Hapus rapat
     *
     * Menghapus rapat berstatus `scheduled` yang belum punya rekaman maupun notula, misalnya karena undangan
     * dibatalkan. Rapat yang sudah mulai direkam dijawab 409 dan tetap tersimpan. Penghapusan tercatat di log
     * aktivitas beserta nama acara, tanggal, dan referensi eksternalnya. Menghapus rapat yang sudah tidak ada
     * dijawab 404. Pemilik token harus admin atau notulis rapat itu; selain itu 403.
     *
     * @group Rapat
     *
     * @authenticated
     *
     * @urlParam id string required ID rapat (ULID). Example: 01jb2v9k3m4n5p6q7r8s9t0vwx
     *
     * @response 204 scenario="Rapat dihapus" {}
     * @response 401 scenario="Tanpa token atau token tidak dikenal" {"message":"Unauthenticated."}
     * @response 403 scenario="Akun pemilik token dinonaktifkan" {"message":"Akun pemilik token dinonaktifkan."}
     * @response 403 scenario="Token tanpa kemampuan meetings:write" {"message":"Token ini tidak punya kemampuan meetings:write. Minta admin SINORA membuat token dengan kemampuan itu."}
     * @response 404 scenario="Rapat tidak ditemukan" {"message":"Rapat tidak ditemukan."}
     * @response 409 scenario="Rapat sudah direkam atau diproses" {"message":"Rapat sudah direkam atau diproses sehingga tidak bisa dihapus."}
     * @response 429 scenario="Melebihi 60 permintaan per menit" {"message":"Too Many Attempts."}
     */
    public function __invoke(Request $request, Meeting $meeting): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless(Gate::forUser($user)->allows('view', $meeting), 403, 'Token ini tidak berhak membaca rapat tersebut.');
        abort_unless(Gate::forUser($user)->allows('update', $meeting), 403, 'Pemilik token tidak boleh menghapus rapat ini.');

        DB::transaction(function () use ($meeting, $user, $request): void {
            $locked = Meeting::query()->lockForUpdate()->findOrFail($meeting->id);
            abort_unless(MeetingApiInput::stillScheduled($locked), 409, 'Rapat sudah direkam atau diproses sehingga tidak bisa dihapus.');

            activity()
                ->causedBy($user)
                ->event('meeting_deleted')
                ->withProperties([
                    'via' => 'api',
                    'token_id' => data_get($user->currentAccessToken(), 'id'),
                    'meeting_id' => $locked->id,
                    'title' => $locked->title,
                    'date' => $locked->date->toDateString(),
                    'external_ref' => $locked->external_ref,
                    'ip' => $request->ip(),
                ])
                ->log('Rapat dihapus lewat API');

            $locked->delete();
        });

        return response()->noContent();
    }
}
