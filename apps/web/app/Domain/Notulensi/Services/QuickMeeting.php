<?php

namespace App\Domain\Notulensi\Services;

use App\Domain\Notulensi\Formatters\MeetingTimeFormatter;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Carbon;

/**
 * Rekam Sekarang: rapat mendadak dibuat tanpa formulir supaya perekaman bisa segera dimulai.
 * Judul sementara mengikuti waktu mulai (WITA); tempat dan pimpinan dilengkapi sambil rapat
 * atau setelahnya. Notula tidak dapat diajukan untuk tanda tangan sebelum datanya lengkap
 * (`Meeting::missingDetails()`), jadi PDF resmi tidak pernah terbit dengan kolom kosong.
 */
final class QuickMeeting
{
    public function create(User $by): Meeting
    {
        $now = Carbon::now(MeetingTimeFormatter::TIMEZONE);

        $meeting = Meeting::query()->create([
            'title' => 'Rapat '.MeetingTimeFormatter::hariTanggal($now).', '.$now->format('H.i').' '.MeetingTimeFormatter::ZONE,
            'date' => $now->toDateString(),
            'start_time' => $now->format('H:i').':00',
            'location' => '',
            'chair_name' => null,
            'secretary_user_id' => $by->id,
            'created_by' => $by->id,
            'status' => MeetingStatus::Scheduled,
            'require_chair_signature' => in_array('pimpinan', (array) Settings::get('penandatangan.default', ['notulis']), true),
        ]);

        activity()->performedOn($meeting)->causedBy($by)->event('meeting_quick_created')
            ->log('Rapat dibuat lewat Rekam Sekarang');

        return $meeting;
    }
}
