<?php

namespace Tests\Feature\Ai;

use App\Domain\Notulensi\Ai\AiPublicUrl;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * URL layanan AI untuk peramban: AI_PUBLIC_URL, atau pemetaan per host dari
 * AI_PUBLIC_URL_BY_HOST (cocok persis, tanpa aturan yang ditulis di kode).
 */
class AiPublicUrlTest extends TestCase
{
    public function test_default_url_is_used_without_a_host_map(): void
    {
        config(['sinora.ai_public_url' => 'https://ai.contoh.ts.net:8443/', 'sinora.ai_public_url_by_host' => null]);

        $this->assertSame('https://ai.contoh.ts.net:8443', AiPublicUrl::for('localhost'));
        $this->assertSame('https://ai.contoh.ts.net:8443', AiPublicUrl::for('100.64.0.10'));
    }

    public function test_mapped_host_wins_and_other_hosts_use_the_default(): void
    {
        config([
            'sinora.ai_public_url' => 'https://ai.contoh.ts.net:8443',
            'sinora.ai_public_url_by_host' => ' localhost = http://localhost:8100/ , 100.64.0.10=http://100.64.0.10:8100,',
        ]);

        $this->assertSame('http://localhost:8100', AiPublicUrl::for('localhost'));
        $this->assertSame('http://localhost:8100', AiPublicUrl::for('LOCALHOST'));
        $this->assertSame('http://100.64.0.10:8100', AiPublicUrl::for('100.64.0.10'));
        // Cocok persis: tidak ada pencocokan awalan atau pola.
        $this->assertSame('https://ai.contoh.ts.net:8443', AiPublicUrl::for('100.64.0.11'));
        $this->assertSame('https://ai.contoh.ts.net:8443', AiPublicUrl::for('127.0.0.1'));
        $this->assertSame('https://ai.contoh.ts.net:8443', AiPublicUrl::for('web.contoh.ts.net'));
    }

    public function test_invalid_entries_are_ignored_and_logged(): void
    {
        Log::spy();
        config([
            'sinora.ai_public_url' => 'https://ai.contoh.test',
            'sinora.ai_public_url_by_host' => 'localhost,=http://a.test,b.test=ftp://b.test,c.test=bukan url,d.test=http://d.test',
        ]);

        $this->assertSame(['d.test' => 'http://d.test'], AiPublicUrl::hostMap());
        $this->assertSame('https://ai.contoh.test', AiPublicUrl::for('localhost'));
        Log::shouldHaveReceived('warning')->times(8);
    }

    public function test_null_when_nothing_is_configured(): void
    {
        config(['sinora.ai_public_url' => '', 'sinora.ai_public_url_by_host' => '']);

        $this->assertNull(AiPublicUrl::for('localhost'));

        config(['sinora.ai_public_url_by_host' => 'localhost=http://localhost:8100']);

        $this->assertSame('http://localhost:8100', AiPublicUrl::for('localhost'));
        $this->assertNull(AiPublicUrl::for('web.test'));
    }
}
