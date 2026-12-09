<?php

namespace App\Support;

use App\Http\Controllers\Api\MeetingMinutesController;
use ReflectionMethod;

/**
 * Isi halaman Dokumentasi API di aplikasi, dibaca dari anotasi Scribe di
 * `MeetingMinutesController::__invoke`. Sumbernya sama dengan `docs/api/`
 * (`composer docs:api`), jadi halaman ini tidak bisa tertinggal dari API.
 */
final class ApiDocumentation
{
    /** Berkas unduhan: salinan `docs/api/` di `resources/api/` karena `docs/` tidak ikut dirilis. */
    public const DOWNLOADS = [
        'openapi.yaml' => 'application/yaml',
        'collection.json' => 'application/json',
    ];

    /** Alamat contoh di berkas hasil Scribe; diganti alamat SINORA ini saat diunduh. */
    public const PLACEHOLDER_URL = 'https://sinora.example.go.id';

    public const PATH = '/api/v1/meetings/{meeting_id}/minutes';

    private string $doc;

    public function __construct()
    {
        $this->doc = (string) (new ReflectionMethod(MeetingMinutesController::class, '__invoke'))->getDocComment();
    }

    /**
     * Baris-baris docblock tanpa penanda komentar.
     *
     * @return list<string>
     */
    private function lines(): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $this->doc) ?: [] as $line) {
            $line = (string) preg_replace('/^\s*(\/\*\*|\*\/|\*)\s?/', '', $line);
            $lines[] = rtrim($line);
        }

        return $lines;
    }

    public function summary(): string
    {
        foreach ($this->lines() as $line) {
            if ($line !== '') {
                return $line;
            }
        }

        return '';
    }

    /** Paragraf penjelasan setelah judul, sebelum tag pertama, digabung menjadi satu kalimat utuh. */
    public function description(): string
    {
        $body = [];
        $started = false;
        foreach ($this->lines() as $line) {
            if (str_starts_with($line, '@')) {
                break;
            }
            if (! $started) {
                $started = $line !== '';

                continue;
            }
            $body[] = $line;
        }

        return trim((string) preg_replace('/\s+/', ' ', implode(' ', $body)));
    }

    /** Keterangan parameter `meeting_id` tanpa bagian `Example:`. */
    public function meetingIdDescription(): string
    {
        preg_match('/@urlParam meeting_id \S+ required (.*?)(?: Example: (\S+))?$/m', $this->doc, $match);

        return trim($match[1] ?? '');
    }

    public function exampleMeetingId(): string
    {
        preg_match('/@urlParam meeting_id .* Example: (\S+)$/m', $this->doc, $match);

        return $match[1] ?? '';
    }

    /**
     * Respons terdokumentasi, berurutan: kode status, skenario, dan isi (JSON yang sudah diurai).
     *
     * @return list<array{status: int, scenario: string, body: array<mixed>}>
     */
    public function responses(): array
    {
        preg_match_all('/@response (\d{3}) scenario="([^"]*)" (\{.*\})\s*$/m', $this->doc, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m): array => [
            'status' => (int) $m[1],
            'scenario' => $m[2],
            'body' => (array) json_decode($m[3], true, flags: JSON_THROW_ON_ERROR),
        ], $matches);
    }

    /** Contoh respons 200, rapi untuk ditampilkan. */
    public function successExample(): string
    {
        foreach ($this->responses() as $response) {
            if ($response['status'] === 200) {
                return self::prettyJson($response['body']);
            }
        }

        return '{}';
    }

    /**
     * Kolom respons: nama (dengan titik untuk kolom bersarang), tipe, dan keterangan.
     *
     * @return list<array{name: string, type: string, description: string}>
     */
    public function fields(): array
    {
        preg_match_all('/@responseField (\S+) (\S+) (.*)$/m', $this->doc, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m): array => [
            'name' => $m[1],
            'type' => $m[2],
            'description' => trim($m[3]),
        ], $matches);
    }

    /**
     * Isi berkas unduhan dengan alamat contoh diganti alamat aplikasi ini.
     */
    public static function download(string $file, string $baseUrl): string
    {
        $content = (string) file_get_contents(resource_path('api/'.$file));

        $baseUrl = rtrim($baseUrl, '/');

        // Koleksi Postman menulis garis miring sebagai `\/`; ganti kedua bentuk.
        return str_replace(
            [self::PLACEHOLDER_URL, str_replace('/', '\\/', self::PLACEHOLDER_URL)],
            [$baseUrl, str_replace('/', '\\/', $baseUrl)],
            $content,
        );
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function prettyJson(array $data): string
    {
        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
