<?php

namespace App\Domain\Notulensi\Ai;

use InvalidArgumentException;

/**
 * Menerbitkan JWT HS256 untuk layanan AI (`ai_token_claims.schema.json`):
 * klaim `sub` (meeting_id), `scope`, `iat`, `exp`, masa berlaku paling lama
 * 15 menit. Hanya menandatangani; web tidak pernah mem-parse token.
 * Ditulis sendiri (`hash_hmac`) agar tidak menambah dependensi (keputusan K12).
 */
final class AiTokenIssuer
{
    public const SCOPES = ['upload', 'live', 'playback'];

    public const MAX_TTL_SECONDS = 900;

    public function __construct(private readonly string $secret) {}

    /**
     * @throws AiServiceError bila `AI_JWT_SECRET` kosong
     */
    public static function fromConfig(): self
    {
        $secret = config('sinora.ai_jwt_secret');

        if (! is_string($secret) || $secret === '') {
            throw new AiServiceError(0, 'not_configured', 'AI_JWT_SECRET belum diisi.');
        }

        return new self($secret);
    }

    /**
     * @throws InvalidArgumentException bila scope atau masa berlaku tidak sah
     */
    public function issue(string $meetingId, string $scope, int $ttlSeconds = self::MAX_TTL_SECONDS): string
    {
        if (! in_array($scope, self::SCOPES, true)) {
            throw new InvalidArgumentException("Scope token tidak dikenal: {$scope}.");
        }
        if ($ttlSeconds < 1 || $ttlSeconds > self::MAX_TTL_SECONDS) {
            throw new InvalidArgumentException('Masa berlaku token harus 1 sampai 900 detik.');
        }

        $now = time();
        $header = $this->encode(['alg' => 'HS256', 'typ' => 'JWT']);
        $payload = $this->encode(['sub' => $meetingId, 'scope' => $scope, 'iat' => $now, 'exp' => $now + $ttlSeconds]);
        $signature = $this->base64Url(hash_hmac('sha256', "{$header}.{$payload}", $this->secret, true));

        return "{$header}.{$payload}.{$signature}";
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function encode(array $data): string
    {
        return $this->base64Url(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function base64Url(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
