<?php

namespace App\Domain\Notulensi\Ai;

/**
 * Tanda tangan callback AI → web (kontrak 2.1):
 * `X-Sinora-Signature: sha256=<hex HMAC-SHA256(timestamp + "." + body_mentah, AI_CALLBACK_SECRET)>`
 * dengan `X-Sinora-Timestamp` dalam detik Unix. Ditolak bila selisih jam lebih dari 5 menit.
 */
final class CallbackSignature
{
    public const TIMESTAMP_HEADER = 'X-Sinora-Timestamp';

    public const SIGNATURE_HEADER = 'X-Sinora-Signature';

    public const MAX_SKEW_SECONDS = 300;

    public static function sign(string $secret, string $timestamp, string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }

    public static function valid(string $secret, ?string $timestamp, ?string $signature, string $body, int $now): bool
    {
        if ($secret === '' || $timestamp === null || $signature === null || preg_match('/^\d{1,12}$/', $timestamp) !== 1) {
            return false;
        }

        if (abs($now - (int) $timestamp) > self::MAX_SKEW_SECONDS) {
            return false;
        }

        return hash_equals(self::sign($secret, $timestamp, $body), strtolower(trim($signature)));
    }
}
