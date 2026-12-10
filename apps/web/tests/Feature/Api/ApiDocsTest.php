<?php

namespace Tests\Feature\Api;

use App\Domain\Notulensi\Services\MinutePublishing;
use App\Enums\UserRole;
use App\Http\Controllers\Api\MeetingIndexController;
use App\Http\Controllers\Api\MeetingMinutesController;
use App\Http\Controllers\Api\MeetingShowController;
use App\Http\Controllers\Api\MeetingStoreController;
use App\Http\Controllers\Api\MeetingUpdateController;
use App\Http\Controllers\Api\TokenShowController;
use App\Models\User;
use App\Support\ApiDocumentation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesPublishedMeeting;
use Tests\TestCase;

/**
 * Dokumentasi API (T11): `docs/api/` dibuat Scribe dari anotasi controller
 * (`composer docs:api`), dan halaman Dokumentasi API membaca anotasi yang sama.
 * Tes ini menjaga contoh di dokumentasi tetap sama bentuknya dengan respons API
 * yang sebenarnya, untuk setiap endpoint.
 */
class ApiDocsTest extends TestCase
{
    use CreatesPublishedMeeting;
    use RefreshDatabase;

    /**
     * @return array<mixed>
     */
    private function example(string $controller): array
    {
        $example = app(ApiDocumentation::class)->endpoint($controller)->successExample();
        $this->assertNotNull($example, "Contoh respons berhasil untuk {$controller} tidak ditemukan.");

        return $example['body'];
    }

    /**
     * Bentuk sama: kunci objek sama, butir larik pertama sama bentuknya; `null` boleh menggantikan objek.
     */
    private function assertSameShape(mixed $documented, mixed $actual, string $path = '$'): void
    {
        if (! is_array($documented) || ! is_array($actual)) {
            $this->assertFalse(is_array($documented) && $actual !== null, "{$path}: contoh berupa objek, respons tidak.");
            $this->assertFalse(is_array($actual) && $documented !== null, "{$path}: respons berupa objek, contoh tidak.");

            return;
        }
        if (array_is_list($documented) || array_is_list($actual)) {
            if ($documented !== [] && $actual !== []) {
                $this->assertSameShape($documented[0], $actual[0], $path.'[0]');
            }

            return;
        }
        $this->assertEqualsCanonicalizing(array_keys($documented), array_keys($actual), "{$path}: kunci contoh berbeda dari respons.");
        foreach ($documented as $key => $value) {
            $this->assertSameShape($value, $actual[$key], $path.'.'.$key);
        }
    }

    public function test_documented_examples_have_the_same_shape_as_real_responses(): void
    {
        Storage::fake(MinutePublishing::DISK);
        $meeting = $this->publishedMeeting(['participants' => ['Kepala Bidang'], 'agenda' => 'Laporan', 'external_ref' => 'SIGAP-1']);
        User::factory()->role(UserRole::Notulis)->create(['email' => 'notulis@sinora.test']);
        User::factory()->role(UserRole::Pimpinan)->create(['email' => 'pimpinan@sinora.test']);
        $token = User::factory()->role(UserRole::Admin)->create()->createToken('SIGAP', ['minutes:read', 'meetings:write'])->plainTextToken;
        $this->withToken($token);

        $list = $this->getJson('/api/v1/meetings')->assertOk()->json();
        $this->assertSameShape($this->example(MeetingIndexController::class), $list);

        $detail = $this->getJson("/api/v1/meetings/{$meeting->id}")->assertOk()->json();
        $this->assertSameShape($this->example(MeetingShowController::class), $detail);

        $minutes = $this->getJson("/api/v1/meetings/{$meeting->id}/minutes")->assertOk()->json();
        $this->assertNotEmpty($minutes['rincian']);
        $this->assertSameShape($this->example(MeetingMinutesController::class), $minutes);

        // Contoh isi permintaan di anotasi harus bisa dipakai apa adanya.
        $body = app(ApiDocumentation::class)->endpoint(MeetingStoreController::class)->exampleBody();
        $created = $this->postJson('/api/v1/meetings', $body)->assertCreated()->json();
        $this->assertSameShape($this->example(MeetingStoreController::class), $created);

        $patch = app(ApiDocumentation::class)->endpoint(MeetingUpdateController::class)->exampleBody();
        $updated = $this->patchJson("/api/v1/meetings/{$created['meeting_id']}", $patch)->assertOk()->json();
        $this->assertSameShape($this->example(MeetingUpdateController::class), $updated);

        $this->deleteJson("/api/v1/meetings/{$created['meeting_id']}")->assertNoContent();

        $token = $this->getJson('/api/v1/token')->assertOk()->json();
        $this->assertSameShape($this->example(TokenShowController::class), $token);
    }

    public function test_generated_docs_cover_every_endpoint_status_and_field(): void
    {
        $dir = base_path('../../docs/api');
        $this->assertFileExists($dir.'/index.html');
        $this->assertFileExists($dir.'/collection.json');
        $openapi = (string) file_get_contents($dir.'/openapi.yaml');
        $html = (string) file_get_contents($dir.'/index.html');

        $this->assertStringNotContainsString('internal/ai/callback', $openapi);
        foreach (app(ApiDocumentation::class)->endpoints() as $endpoint) {
            $this->assertMatchesRegularExpression(
                '#^  \'?'.preg_quote($endpoint->path, '#').'\'?:$#m',
                $openapi,
                "{$endpoint->path} tidak ada di OpenAPI; jalankan composer docs:api.",
            );
            $this->assertStringContainsString("summary: '{$endpoint->summary()}'", $openapi);
            foreach ($endpoint->responses() as $response) {
                $this->assertMatchesRegularExpression('/^\s+'.$response['status'].':$/m', $openapi, "Respons {$response['status']} tidak terdokumentasi.");
            }
            foreach ($endpoint->fields() as $field) {
                $leaf = (string) preg_replace('/^.*[.\]]/', '', $field['name']);
                $this->assertStringContainsString($leaf.':', $openapi, "Kolom {$field['name']} tidak ada di OpenAPI; jalankan composer docs:api.");
            }
        }
        $this->assertStringContainsString('minutes:read', $html);
        $this->assertStringContainsString('meetings:write', $html);
        $this->assertStringContainsString('Pengantar', $html);
    }

    public function test_scribe_config_is_empty_without_the_dev_dependency(): void
    {
        // Di server (composer install --no-dev) kelas Scribe tidak ada; konfigurasi tidak boleh memuatnya.
        $source = (string) file_get_contents(config_path('scribe.php'));
        $guard = strpos($source, 'if (! class_exists(Defaults::class))');
        $this->assertNotFalse($guard);
        $this->assertLessThan(strpos($source, 'AuthIn::BEARER'), $guard);
    }
}
