<?php

namespace App\Support;

use App\Models\AppSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan aplikasi yang diatur Administrator (B6.6, KF-20, KNF-07).
 *
 * Urutan baca: nilai tersimpan (cache, invalidasi saat disimpan) → config('sinora.<kunci>') → $default.
 * Nilai bawaan B6.6 ditanam oleh migrasi create_app_settings_table.
 */
final class Settings
{
    /** Nilai bawaan B6.6; juga dipakai migrasi untuk menanam baris awal. */
    public const DEFAULTS = [
        'instansi.nama' => 'Badan Riset dan Inovasi Daerah Kota Makassar',
        'instansi.alamat' => '',
        'instansi.kop_baris' => ['PEMERINTAH KOTA MAKASSAR', 'BADAN RISET DAN INOVASI DAERAH'],
        'instansi.logo_kiri_path' => null,
        'instansi.logo_kanan_path' => null,
        'penandatangan.default' => ['notulis'],
        'retensi.audio_hari' => null,
    ];

    private const CACHE_KEY = 'sinora.app_settings';

    public static function get(string $key, mixed $default = null): mixed
    {
        $stored = self::all();

        if (array_key_exists($key, $stored)) {
            return $stored[$key];
        }

        return config('sinora.'.$key, $default);
    }

    public static function set(string $key, mixed $value): void
    {
        AppSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed>
     */
    public static function all(): array
    {
        /** @var array<string, mixed> */
        return Cache::rememberForever(
            self::CACHE_KEY,
            fn (): array => AppSetting::query()->get()->mapWithKeys(fn (AppSetting $s): array => [$s->key => $s->value])->all(),
        );
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
