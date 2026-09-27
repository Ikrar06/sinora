<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Kunci konfigurasi wajib shared hosting (ADR-003, docs/roles/ROLE_A_WEB.md
 * A6.12): tanpa Redis, antrean/cache/sesi memakai driver `database` di
 * `.env.example`, dan antarmuka berbahasa Indonesia (KNF-23).
 *
 * Driver database sengaja TIDAK dites lewat config() di sini: phpunit.xml
 * memakai sqlite in-memory + cache/session array + antrean sync demi
 * kecepatan suite tes, terlepas dari default `.env.example`. Yang perlu
 * dikunci adalah apa yang dikirim ke pengembang dan produksi, bukan apa
 * yang dipakai saat tes berjalan.
 */
class ShellCompatibilityTest extends TestCase
{
    public function test_env_example_uses_database_driver_for_queue_cache_and_session(): void
    {
        $envExample = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString("\nQUEUE_CONNECTION=database\n", $envExample);
        $this->assertStringContainsString("\nCACHE_STORE=database\n", $envExample);
        $this->assertStringContainsString("\nSESSION_DRIVER=database\n", $envExample);
    }

    public function test_env_example_defaults_to_indonesian_locale(): void
    {
        $envExample = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString("\nAPP_LOCALE=id\n", $envExample);
    }

    public function test_env_example_ends_inactive_sessions_after_30_minutes(): void
    {
        // KNF-05: akhiri sesi pengguna yang tidak aktif selama 30 menit.
        $envExample = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString("\nSESSION_LIFETIME=30\n", $envExample);
    }

    public function test_env_example_uses_separate_ai_secrets_from_contract_2_1(): void
    {
        // Kontrak 2.1: AI_SHARED_SECRET dipecah menjadi tiga rahasia terpisah.
        $envExample = file_get_contents(base_path('.env.example'));

        $this->assertStringContainsString("\nAI_API_KEY=", $envExample);
        $this->assertStringContainsString("\nAI_JWT_SECRET=", $envExample);
        $this->assertStringContainsString("\nAI_CALLBACK_SECRET=", $envExample);
        $this->assertStringNotContainsString('AI_SHARED_SECRET', $envExample);
    }

    public function test_config_reads_separate_ai_secrets(): void
    {
        $config = require base_path('config/sinora.php');

        $this->assertArrayHasKey('ai_api_key', $config);
        $this->assertArrayHasKey('ai_jwt_secret', $config);
        $this->assertArrayHasKey('ai_callback_secret', $config);
        $this->assertArrayNotHasKey('ai_shared_secret', $config);
    }

    public function test_default_locale_is_indonesian(): void
    {
        $this->assertSame('id', config('app.locale'));
        $this->assertSame('id', app()->getLocale());
    }
}
