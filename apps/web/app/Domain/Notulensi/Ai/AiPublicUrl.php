<?php

namespace App\Domain\Notulensi\Ai;

use Illuminate\Support\Facades\Log;

/**
 * URL layanan AI yang dipakai peramban (unggah bertahap, playback).
 *
 * Bawaan `AI_PUBLIC_URL`. Satu instans web bisa dibuka lewat beberapa host
 * (mis. localhost di mesin itu sendiri, IP Tailnet, dan Funnel publik);
 * `AI_PUBLIC_URL_BY_HOST` memetakan host persis ke URL AI yang lebih dekat
 * agar unggahan besar tidak memutar lewat relay publik. Format:
 * `host=url,host=url`, host tanpa port. Host dari permintaan dikendalikan klien,
 * jadi hanya URL yang ada di konfigurasi yang bisa terpilih.
 */
final class AiPublicUrl
{
    /**
     * URL AI tanpa garis miring penutup untuk peramban yang membuka web lewat
     * `$host`, atau null bila belum dikonfigurasi.
     */
    public static function for(string $host): ?string
    {
        $url = self::hostMap()[strtolower($host)] ?? config('sinora.ai_public_url');

        return is_string($url) && $url !== '' ? rtrim($url, '/') : null;
    }

    /**
     * @return array<string, string>
     */
    public static function hostMap(): array
    {
        $raw = config('sinora.ai_public_url_by_host');
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $map = [];
        foreach (explode(',', $raw) as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }

            [$host, $url] = array_map('trim', explode('=', $entry, 2)) + [1 => ''];

            if ($host === '' || ! self::isHttpUrl($url)) {
                Log::warning('Entri AI_PUBLIC_URL_BY_HOST diabaikan karena bukan host=url http(s).', ['entri' => $entry]);

                continue;
            }

            $map[strtolower($host)] = $url;
        }

        return $map;
    }

    private static function isHttpUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }
}
