<?php

namespace Tests\Feature\Ai;

use App\Domain\Notulensi\Ai\AiServiceError;
use App\Domain\Notulensi\Ai\AiTokenIssuer;
use InvalidArgumentException;
use Tests\Support\ContractSchema;
use Tests\TestCase;

class AiTokenIssuerTest extends TestCase
{
    public function test_token_has_three_parts_a_hs256_header_and_a_valid_signature(): void
    {
        $token = (new AiTokenIssuer('rahasia-uji'))->issue('01J8Z6Q4X1ABCDEF1234567890', 'upload');

        $parts = explode('.', $token);
        $this->assertCount(3, $parts);
        $this->assertSame(['alg' => 'HS256', 'typ' => 'JWT'], $this->decode($parts[0]));
        $this->assertSame(
            rtrim(strtr(base64_encode(hash_hmac('sha256', "{$parts[0]}.{$parts[1]}", 'rahasia-uji', true)), '+/', '-_'), '='),
            $parts[2],
        );
        $this->assertStringNotContainsString('=', $token);
    }

    public function test_claims_match_the_schema_and_ttl_is_at_most_fifteen_minutes(): void
    {
        $token = (new AiTokenIssuer('rahasia-uji'))->issue('01J8Z6Q4X1ABCDEF1234567890', 'playback', 600);

        $claims = $this->decode(explode('.', $token)[1]);

        $this->assertSame([], ContractSchema::errors('ai_token_claims.schema.json', $claims));
        $this->assertSame('01J8Z6Q4X1ABCDEF1234567890', $claims['sub']);
        $this->assertSame('playback', $claims['scope']);
        $this->assertSame(600, $claims['exp'] - $claims['iat']);
    }

    public function test_default_ttl_is_the_maximum(): void
    {
        $claims = $this->decode(explode('.', (new AiTokenIssuer('k'))->issue('m', 'live'))[1]);

        $this->assertSame(900, $claims['exp'] - $claims['iat']);
    }

    public function test_unknown_scope_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new AiTokenIssuer('k'))->issue('m', 'admin');
    }

    public function test_ttl_outside_one_to_nine_hundred_is_rejected(): void
    {
        foreach ([0, 901] as $ttl) {
            try {
                (new AiTokenIssuer('k'))->issue('m', 'upload', $ttl);
                $this->fail('InvalidArgumentException seharusnya dilempar.');
            } catch (InvalidArgumentException) {
                // diharapkan
            }
        }

        $this->assertTrue(true);
    }

    public function test_missing_secret_is_reported(): void
    {
        config(['sinora.ai_jwt_secret' => null]);

        try {
            AiTokenIssuer::fromConfig();
            $this->fail('AiServiceError seharusnya dilempar.');
        } catch (AiServiceError $e) {
            $this->assertSame('not_configured', $e->errorCode);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $segment): array
    {
        return json_decode(base64_decode(strtr($segment, '-_', '+/')), true, flags: JSON_THROW_ON_ERROR);
    }
}
