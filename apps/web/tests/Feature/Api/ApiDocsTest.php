<?php

namespace Tests\Feature\Api;

use App\Domain\Notulensi\Services\MinuteReview;
use App\Enums\UserRole;
use App\Http\Controllers\Api\MeetingMinutesController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Dokumentasi API (T11): `docs/api/` dibuat Scribe dari anotasi controller
 * (`composer docs:api`). Tes ini menjaga contoh di dokumentasi tetap sama
 * bentuknya dengan respons API yang sebenarnya.
 */
class ApiDocsTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function documentedExample(): array
    {
        $doc = (string) (new ReflectionMethod(MeetingMinutesController::class, '__invoke'))->getDocComment();
        $this->assertSame(1, preg_match('/@response 200 [^{]*(\{.*\})\s*$/m', $doc, $match), 'Anotasi @response 200 tidak ditemukan.');

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<mixed>  $data
     * @return list<string>
     */
    private function keyPaths(array $data, string $prefix = ''): array
    {
        $paths = [];
        foreach ($data as $key => $value) {
            if (is_int($key)) {
                continue;
            }
            $paths[] = $prefix.$key;
            if (is_array($value)) {
                array_push($paths, ...$this->keyPaths($value, $prefix.$key.'.'));
            }
        }
        sort($paths);

        return $paths;
    }

    public function test_documented_example_has_the_same_fields_as_the_real_response(): void
    {
        $meeting = $this->importedMeeting(['location' => 'Ruang Rapat Brida', 'chair_name' => 'Kepala Bidang']);
        app(MinuteReview::class)->confirmAll($meeting->currentMinute()->sole(), $meeting->secretary);
        $token = User::factory()->role(UserRole::Admin)->create()->createToken('SIGAP', ['minutes:read'])->plainTextToken;

        $actual = $this->withToken($token)->getJson("/api/v1/meetings/{$meeting->id}/minutes")->assertOk()->json();

        $this->assertSame($this->keyPaths($actual), $this->keyPaths($this->documentedExample()));
    }

    public function test_generated_docs_cover_the_endpoint_and_every_documented_field(): void
    {
        $dir = base_path('../../docs/api');
        $this->assertFileExists($dir.'/index.html');
        $this->assertFileExists($dir.'/collection.json');
        $openapi = (string) file_get_contents($dir.'/openapi.yaml');
        $html = (string) file_get_contents($dir.'/index.html');

        $this->assertStringContainsString('/api/v1/meetings/{meeting_id}/minutes', $openapi);
        $this->assertStringNotContainsString('internal/ai/callback', $openapi);
        foreach ([200, 401, 403, 404, 409, 429] as $status) {
            $this->assertMatchesRegularExpression('/^\s+'.$status.':$/m', $openapi, "Respons $status tidak terdokumentasi.");
        }
        foreach ($this->keyPaths($this->documentedExample()) as $path) {
            $field = str_contains($path, '.') ? substr((string) strrchr($path, '.'), 1) : $path;
            $this->assertStringContainsString($field.':', $openapi, "Field $path tidak ada di OpenAPI; jalankan composer docs:api.");
        }
        $this->assertStringContainsString('minutes:read', $html);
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
