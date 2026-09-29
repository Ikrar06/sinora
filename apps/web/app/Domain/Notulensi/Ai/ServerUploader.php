<?php

namespace App\Domain\Notulensi\Ai;

use App\Domain\Notulensi\Exceptions\CannotStartAiJob;
use App\Models\Meeting;
use Illuminate\Support\Sleep;

/**
 * Mengunggah berkas audio dari server ke layanan AI secara bertahap, untuk uji
 * integrasi dan alat bantu operator. Alur produksi mengunggah dari peramban
 * (A6.1). Berkas dibaca per bagian, tidak dimuat seluruhnya.
 */
final class ServerUploader
{
    private const MIME = [
        'wav' => 'audio/wav',
        'mp3' => 'audio/mpeg',
        'm4a' => 'audio/mp4',
        'ogg' => 'audio/ogg',
        'webm' => 'audio/webm',
        'flac' => 'audio/flac',
    ];

    private const READY_TIMEOUT_SECONDS = 60;

    public function __construct(
        private readonly AiServiceClient $client,
        private readonly AiTokenIssuer $tokens,
    ) {}

    /**
     * @return string `upload_id` yang siap dipakai `AiJobStarter::prepare()`
     *
     * @throws CannotStartAiJob
     * @throws AiServiceError
     */
    public function upload(Meeting $meeting, string $path): string
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new CannotStartAiJob("Berkas {$path} tidak ada atau tidak dapat dibaca.");
        }

        $mime = self::MIME[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        if ($mime === null) {
            throw new CannotStartAiJob('Format berkas tidak didukung; pakai '.implode(', ', array_keys(self::MIME)).'.');
        }

        $size = filesize($path);
        if ($size === false || $size < 1) {
            throw new CannotStartAiJob("Berkas {$path} kosong.");
        }

        $created = $this->client->createUpload($this->token($meeting), [
            'meeting_id' => $meeting->id,
            'filename' => basename($path),
            'mime' => $mime,
            'size_bytes' => $size,
        ]);
        $uploadId = $created['upload_id'] ?? null;
        $partSize = $created['part_size_bytes'] ?? null;
        if (! is_string($uploadId) || $uploadId === '' || ! is_int($partSize) || $partSize < 1) {
            throw new AiServiceError(0, 'invalid_response', 'Layanan AI tidak mengembalikan upload_id atau part_size_bytes.');
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new CannotStartAiJob("Berkas {$path} tidak dapat dibuka.");
        }

        try {
            $parts = 0;
            while (($chunk = $this->readChunk($handle, $partSize)) !== '') {
                $parts++;
                $this->putPartWithRetry($meeting, $uploadId, $parts, $chunk);
            }
        } finally {
            fclose($handle);
        }

        $status = $this->client->completeUpload($this->token($meeting), $uploadId, $parts);

        return $this->waitUntilReady($uploadId, $status);
    }

    /**
     * PUT bagian idempoten sampai `complete`, jadi galat sementara diulang satu kali.
     *
     * @throws AiServiceError
     */
    private function putPartWithRetry(Meeting $meeting, string $uploadId, int $partNo, string $bytes): void
    {
        try {
            $this->client->putPart($this->token($meeting), $uploadId, $partNo, $bytes);
        } catch (AiServiceError $e) {
            if ($e->isPermanent()) {
                throw $e;
            }

            Sleep::for(2)->seconds();
            $this->client->putPart($this->token($meeting), $uploadId, $partNo, $bytes);
        }
    }

    /**
     * @param  array<string, mixed>  $status
     *
     * @throws CannotStartAiJob
     * @throws AiServiceError
     */
    private function waitUntilReady(string $uploadId, array $status): string
    {
        $deadline = now()->addSeconds(self::READY_TIMEOUT_SECONDS);

        while (($status['status'] ?? null) !== 'ready') {
            if (in_array($status['status'] ?? null, ['failed', 'deleted'], true) || now()->greaterThanOrEqualTo($deadline)) {
                throw new CannotStartAiJob("Unggahan {$uploadId} tidak menjadi siap (status ".(is_string($status['status'] ?? null) ? $status['status'] : 'tidak diketahui').').');
            }

            Sleep::for(1)->second();
            $status = $this->client->uploadStatus($uploadId);
        }

        return $uploadId;
    }

    /**
     * @param  resource  $handle
     */
    private function readChunk($handle, int $size): string
    {
        $buffer = '';
        while (strlen($buffer) < $size && ! feof($handle)) {
            $read = fread($handle, $size - strlen($buffer));
            if ($read === false || $read === '') {
                break;
            }
            $buffer .= $read;
        }

        return $buffer;
    }

    private function token(Meeting $meeting): string
    {
        return $this->tokens->issue($meeting->id, 'upload');
    }
}
