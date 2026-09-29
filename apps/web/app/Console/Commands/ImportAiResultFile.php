<?php

namespace App\Console\Commands;

use App\Domain\Notulensi\Exceptions\InvalidAiResult;
use App\Domain\Notulensi\Exceptions\MinutesAlreadyExist;
use App\Domain\Notulensi\Services\AiResultImporter;
use App\Enums\MinuteSection;
use App\Models\Meeting;
use Illuminate\Console\Command;
use JsonException;

class ImportAiResultFile extends Command
{
    protected $signature = 'sinora:impor-hasil-ai
        {rapat : ID rapat (ULID)}
        {berkas : Path berkas JSON AiResult}
        {--ganti-meeting-id : Ganti meeting_id di JSON dengan ID rapat ini}';

    protected $description = 'Impor berkas AiResult (JSON) ke sebuah rapat setelah divalidasi terhadap skema kontrak';

    public function handle(AiResultImporter $importer): int
    {
        $meeting = Meeting::query()->find($this->argument('rapat'));
        if (! $meeting instanceof Meeting) {
            $this->error("Rapat {$this->argument('rapat')} tidak ditemukan.");

            return self::FAILURE;
        }

        $path = (string) $this->argument('berkas');
        $json = is_file($path) ? @file_get_contents($path) : false;
        if ($json === false) {
            $this->error("Berkas {$path} tidak ada atau tidak dapat dibaca.");

            return self::FAILURE;
        }

        if ($this->option('ganti-meeting-id')) {
            if (str_starts_with($json, "\xEF\xBB\xBF")) {
                $json = substr($json, 3);
            }

            try {
                $object = json_decode($json, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                $this->error('Hasil AI ditolak:');
                $this->line('- JSON tidak valid: '.$e->getMessage());

                return self::FAILURE;
            }
            if (! $object instanceof \stdClass) {
                $this->error('Hasil AI ditolak:');
                $this->line('- skema: isi berkas bukan objek JSON');

                return self::FAILURE;
            }
            $object->meeting_id = $meeting->id;
            $json = json_encode($object, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
        }

        try {
            $minute = $importer->importJson($meeting, $json);
        } catch (InvalidAiResult $e) {
            $this->error('Hasil AI ditolak:');
            foreach (array_slice($e->problems, 0, 20) as $problem) {
                $this->line("- {$problem}");
            }

            return self::FAILURE;
        } catch (MinutesAlreadyExist) {
            $this->error('Rapat ini sudah punya notula; impor dibatalkan.');

            return self::FAILURE;
        }

        $this->info('Hasil AI diimpor.');
        $this->table(['Ringkasan', 'Nilai'], [
            ['Versi kerja', $minute->version],
            ['Paragraf jalannya rapat', $minute->narrative()->count()],
            ['Butir rincian', $minute->items()->where('section', '!=', MinuteSection::JalannyaRapat)->count()],
            ['Bagian bertanda', $minute->items()->where('flagged', true)->count()],
            ['Segmen transkrip', $meeting->transcriptSegments()->count()],
        ]);
        $this->line('Editor: '.route('meetings.editor', $meeting));

        return self::SUCCESS;
    }
}
