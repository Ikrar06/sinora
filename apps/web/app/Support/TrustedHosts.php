<?php

namespace App\Support;

/**
 * Daftar host tepercaya untuk middleware TrustHosts (cegah peracunan Host header, mis.
 * tautan reset kata sandi ke domain penyerang). Host `APP_URL` dan subdomainnya selalu
 * dipercaya oleh middleware; `TRUSTED_HOSTS` menambah host lain (dipisah koma), bawaan
 * `localhost,127.0.0.1` untuk akses dari PC demo sendiri. Middleware ini tidak aktif saat
 * APP_ENV=local, jadi demo publik harus berjalan dengan APP_ENV=production.
 */
final class TrustedHosts
{
    /**
     * @return list<string> pola regex untuk TrustHosts
     */
    public static function patterns(?string $hosts): array
    {
        $patterns = [];
        foreach (explode(',', (string) $hosts) as $host) {
            $host = strtolower(trim($host));
            if ($host !== '') {
                $patterns[] = '^'.preg_quote($host).'$';
            }
        }

        return $patterns;
    }
}
