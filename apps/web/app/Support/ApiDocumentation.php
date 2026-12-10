<?php

namespace App\Support;

use App\Http\Controllers\Api\MeetingDestroyController;
use App\Http\Controllers\Api\MeetingIndexController;
use App\Http\Controllers\Api\MeetingMinutesController;
use App\Http\Controllers\Api\MeetingPdfController;
use App\Http\Controllers\Api\MeetingShowController;
use App\Http\Controllers\Api\MeetingStoreController;
use App\Http\Controllers\Api\MeetingUpdateController;
use App\Http\Controllers\Api\TokenShowController;
use App\Livewire\Admin\ApiTokenIndex;

/**
 * Isi halaman Dokumentasi API di aplikasi: daftar endpoint KF-17, masing-masing dibaca
 * dari anotasi Scribe controller-nya (`ApiEndpointDoc`). Sumbernya sama dengan
 * `docs/api/` (`composer docs:api`), jadi halaman ini tidak bisa tertinggal dari API.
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

    /**
     * Endpoint berurutan seperti alur pemakaian: cek token, cari rapat, lihat detail, ambil notula, unduh PDF,
     * lalu buat, ubah, dan hapus rapat dari undangan.
     *
     * @return list<ApiEndpointDoc>
     */
    public function endpoints(): array
    {
        return [
            new ApiEndpointDoc('GET', '/api/v1/token', TokenShowController::class, 'token aktif apa pun'),
            new ApiEndpointDoc('GET', '/api/v1/meetings', MeetingIndexController::class, ApiTokenIndex::ABILITY),
            new ApiEndpointDoc('GET', '/api/v1/meetings/{id}', MeetingShowController::class, ApiTokenIndex::ABILITY),
            new ApiEndpointDoc('GET', '/api/v1/meetings/{meeting_id}/minutes', MeetingMinutesController::class, ApiTokenIndex::ABILITY),
            new ApiEndpointDoc('GET', '/api/v1/meetings/{meeting_id}/document', MeetingPdfController::class, ApiTokenIndex::ABILITY),
            new ApiEndpointDoc('POST', '/api/v1/meetings', MeetingStoreController::class, ApiTokenIndex::WRITE_ABILITY),
            new ApiEndpointDoc('PATCH', '/api/v1/meetings/{id}', MeetingUpdateController::class, ApiTokenIndex::WRITE_ABILITY),
            new ApiEndpointDoc('DELETE', '/api/v1/meetings/{id}', MeetingDestroyController::class, ApiTokenIndex::WRITE_ABILITY),
        ];
    }

    public function endpoint(string $controller): ApiEndpointDoc
    {
        foreach ($this->endpoints() as $endpoint) {
            if ($endpoint->controller === $controller) {
                return $endpoint;
            }
        }

        throw new \InvalidArgumentException("Endpoint {$controller} tidak terdaftar.");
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

    /**
     * Larik PHP bergaya Laravel untuk contoh permintaan (`['kunci' => 'nilai']`).
     *
     * @param  array<mixed>  $data
     */
    public static function phpArray(array $data, int $indent = 1): string
    {
        $pad = str_repeat('    ', $indent);
        $lines = [];
        foreach ($data as $key => $value) {
            $rendered = match (true) {
                is_array($value) => '['.implode(', ', array_map(fn ($v): string => var_export($v, true), $value)).']',
                is_bool($value) => $value ? 'true' : 'false',
                default => var_export($value, true),
            };
            $lines[] = $pad.(is_int($key) ? '' : var_export($key, true).' => ').$rendered.',';
        }

        return "[\n".implode("\n", $lines)."\n".str_repeat('    ', $indent - 1).']';
    }
}
