<?php

namespace Database\Seeders;

use App\Domain\Notulensi\Services\AiResultImporter;
use App\Enums\AiJobStatus;
use App\Enums\MeetingStatus;
use App\Enums\RecordingSource;
use App\Enums\UploadStatus;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Satu rapat demo berisi hasil AI dari fixture kontrak (ROLE_A_WEB.md A4),
 * termasuk `narrative`, agar editor dan notula bisa dicoba tanpa layanan AI.
 * Hanya untuk local/testing.
 *
 * Fixture dibaca dari salinan di `resources/contracts/` karena `contracts/`
 * tidak ikut dirilis; `ContractCopiesTest` menjaga salinan tetap sama.
 * Metadata rapat, unggahan, dan job mengikuti fixture kontrak lain
 * (`ai_job_request`, `upload_status_ready`, `ai_callback_succeeded`).
 *
 * Idempoten: id rapat = `meeting_id` fixture, dan seeder berhenti bila rapat
 * itu sudah ada. Muat ulang dengan `php artisan migrate:fresh --seed`.
 */
class DemoMeetingSeeder extends Seeder
{
    public const FIXTURE = 'contracts/fixtures/ai_result.example.json';

    public function run(AiResultImporter $importer): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $json = (string) file_get_contents(resource_path(self::FIXTURE));

        /** @var array<string, mixed> $result */
        $result = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        if (Meeting::query()->whereKey($result['meeting_id'])->exists()) {
            return;
        }

        // Bukan callOnce: daftar seeder yang sudah dipanggil bersifat statis dan
        // terbawa antartes, padahal basis data sudah di-reset. DemoUserSeeder idempoten.
        $this->call(DemoUserSeeder::class);
        $notulis = User::query()->where('email', 'notulis@sinora.test')->firstOrFail();
        $pimpinan = User::query()->where('email', 'pimpinan@sinora.test')->firstOrFail();

        DB::transaction(function () use ($importer, $json, $result, $notulis, $pimpinan): void {
            $meeting = new Meeting([
                'title' => 'Rapat Koordinasi Verifikasi Berkas Inovasi',
                'date' => '2026-09-21',
                'start_time' => '08:30:00',
                'time_label' => '08.30 WITA - Selesai',
                'location' => 'Ruang Rapat Brida Kota Makassar',
                'agenda' => "1. Verifikasi berkas inovasi\n2. Pembagian tim verifikator per OPD",
                'participants' => ['Kepala Bidang', 'Sekretaris', 'Staf Verifikasi'],
                'participants_summary' => 'Kepala Bidang dan staf verifikasi',
                'chair_name' => $pimpinan->name,
                'chair_user_id' => $pimpinan->id,
                'secretary_user_id' => $notulis->id,
                'status' => MeetingStatus::Processing,
                'created_by' => $notulis->id,
            ]);
            $meeting->id = $result['meeting_id'];
            $meeting->save();

            $recording = $meeting->recordings()->create([
                'source' => RecordingSource::Upload,
                'ai_upload_id' => 'upl_01J8Z6R2M4QWERTY',
                'filename' => 'rapat-koordinasi-verifikasi.mp3',
                'mime' => 'audio/mpeg',
                'size_bytes' => 16842752,
                'duration_ms' => $result['audio']['duration_ms'],
                'sha256' => '4ffb095de549376bf483549b3aacac65e0ed38d4f5acded291dc4e8d47a3841d',
                'upload_status' => UploadStatus::Ready,
                // Audio demo tidak ada di layanan AI, jadi pemutar tidak tersedia.
                'playback_ready' => false,
            ]);

            $job = $meeting->aiJobs()->create([
                'external_job_id' => $result['job_id'],
                'status' => AiJobStatus::Succeeded,
                'stage' => 'done',
                'progress' => 1,
                'last_seq' => 9,
                'started_at' => '2026-09-21 08:01:02',
                'finished_at' => '2026-09-21 08:04:32',
            ]);
            $job->recordings()->attach($recording, ['position' => 1]);

            $importer->importJson($meeting, $json, $job);
        });
    }
}
