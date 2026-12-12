<?php

namespace Tests\Feature\Api;

use App\Domain\Notulensi\Services\MinutePublishing;
use App\Enums\UserRole;
use App\Http\Middleware\EnsureTokenOwnerIsActive;
use App\Models\Meeting;
use App\Models\User;
use App\Support\ApiDocumentation;
use App\Support\ApiEndpointDoc;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CreatesPublishedMeeting;
use Tests\TestCase;

/**
 * Token milik akun yang dinonaktifkan ditolak di semua endpoint API (KF-17, KF-19).
 * Contoh kasus: admin yang keluar dari Brida dinonaktifkan, tetapi token SIGAP buatannya
 * belum dicabut. Sebelumnya hanya endpoint notula, ubah, dan hapus yang menolaknya.
 */
class ApiInactiveOwnerTest extends TestCase
{
    use CreatesPublishedMeeting;
    use RefreshDatabase;

    private Meeting $published;

    private Meeting $scheduled;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(MinutePublishing::DISK);
        // Akun yang dirujuk contoh isi permintaan di anotasi buat rapat.
        User::factory()->role(UserRole::Notulis)->create(['email' => 'notulis@sinora.test']);
        User::factory()->role(UserRole::Pimpinan)->create(['email' => 'pimpinan@sinora.test']);
        $this->published = $this->publishedMeeting();
        $this->scheduled = Meeting::factory()->create(['date' => '2026-12-15']);
    }

    private function send(ApiEndpointDoc $endpoint, string $token): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $meeting = in_array($endpoint->method, ['PATCH', 'DELETE'], true) ? $this->scheduled : $this->published;
        $uri = str_replace(['{id}', '{meeting_id}'], $meeting->id, $endpoint->path);
        $body = in_array($endpoint->method, ['POST', 'PATCH'], true) ? $endpoint->exampleBody() : [];
        if ($endpoint->method === 'PATCH') {
            // Contoh buat dan ubah memakai referensi yang sama; yang dibuat lewat POST sudah memakainya.
            unset($body['referensi_eksternal']);
        }

        return $this->withToken($token)->json($endpoint->method, $uri, $body);
    }

    public function test_every_endpoint_rejects_a_token_whose_owner_is_inactive(): void
    {
        $owner = User::factory()->role(UserRole::Admin)->create(['is_active' => false]);
        $token = $owner->createToken('SIGAP', ['minutes:read', 'meetings:write'])->plainTextToken;
        $meetingsBefore = Meeting::query()->orderBy('id')->get()->toArray();
        $activitiesBefore = Activity::query()->count();

        foreach (app(ApiDocumentation::class)->endpoints() as $endpoint) {
            $this->send($endpoint, $token)
                ->assertForbidden()
                ->assertExactJson(['message' => EnsureTokenOwnerIsActive::MESSAGE]);
        }

        // Tidak ada rapat yang dibuat, diubah, atau dihapus, dan tidak ada akses yang tercatat sebagai berhasil.
        $this->assertSame($meetingsBefore, Meeting::query()->orderBy('id')->get()->toArray());
        $this->assertSame($activitiesBefore, Activity::query()->count());

        // Token yang sama bekerja lagi begitu akunnya diaktifkan: penolakan tadi hanya karena status akun.
        $owner->update(['is_active' => true]);
        foreach (app(ApiDocumentation::class)->endpoints() as $endpoint) {
            $response = $this->send($endpoint, $token);
            $this->assertTrue(
                $response->isSuccessful(),
                "{$endpoint->method} {$endpoint->path} gagal untuk pemilik aktif: ".$response->getContent(),
            );
        }
    }

    public function test_token_stops_working_once_its_owner_is_deactivated(): void
    {
        $owner = User::factory()->role(UserRole::Admin)->create();
        $token = $owner->createToken('SIGAP', ['minutes:read'])->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/token')->assertOk();

        // Dinonaktifkan langsung di basis data, tanpa lewat menu Pengguna yang ikut mencabut token.
        $owner->forceFill(['is_active' => false])->save();
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/v1/meetings')
            ->assertForbidden()
            ->assertJsonPath('message', EnsureTokenOwnerIsActive::MESSAGE);
    }

    public function test_inactive_owner_cannot_tell_existing_meeting_ids_from_unknown_ones(): void
    {
        $owner = User::factory()->role(UserRole::Admin)->create(['is_active' => false]);
        $token = $owner->createToken('SIGAP', ['minutes:read', 'meetings:write'])->plainTextToken;
        $unknown = '01ZZZZZZZZZZZZZZZZZZZZZZZZ';

        foreach (app(ApiDocumentation::class)->endpoints() as $endpoint) {
            if (! str_contains($endpoint->path, '{')) {
                continue;
            }
            $this->app['auth']->forgetGuards();
            $uri = str_replace(['{id}', '{meeting_id}'], $unknown, $endpoint->path);
            $this->withToken($token)->json($endpoint->method, $uri)
                ->assertForbidden()
                ->assertExactJson(['message' => EnsureTokenOwnerIsActive::MESSAGE]);
        }
    }

    public function test_inactive_owner_is_reported_before_missing_abilities(): void
    {
        $owner = User::factory()->role(UserRole::Admin)->create(['is_active' => false]);
        $token = $owner->createToken('SIGAP', ['minutes:read'])->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/meetings', [])
            ->assertForbidden()
            ->assertJsonPath('message', EnsureTokenOwnerIsActive::MESSAGE);
    }

    public function test_every_v1_route_checks_the_token_owner_and_the_callback_does_not(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => str_starts_with($route->uri(), 'api/v1/'));

        $this->assertCount(count(app(ApiDocumentation::class)->endpoints()), $routes);
        foreach ($routes as $route) {
            $this->assertContains(EnsureTokenOwnerIsActive::class, $route->gatherMiddleware(), "{$route->uri()} tidak memeriksa pemilik token.");
        }

        // Callback AI diautentikasi HMAC, bukan token pengguna.
        $callback = Route::getRoutes()->getByName('api.ai.callback');
        $this->assertNotNull($callback);
        $this->assertNotContains(EnsureTokenOwnerIsActive::class, $callback->gatherMiddleware());
    }

    public function test_documentation_lists_the_inactive_owner_response_for_every_endpoint(): void
    {
        foreach (app(ApiDocumentation::class)->endpoints() as $endpoint) {
            $documented = collect($endpoint->responses())
                ->contains(fn (array $response): bool => $response['status'] === 403
                    && $response['body'] === ['message' => EnsureTokenOwnerIsActive::MESSAGE]);

            $this->assertTrue($documented, "{$endpoint->method} {$endpoint->path} belum mendokumentasikan 403 akun nonaktif.");
        }
    }
}
