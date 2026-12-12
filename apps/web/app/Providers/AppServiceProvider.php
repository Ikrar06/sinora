<?php

namespace App\Providers;

use App\Domain\Notulensi\Ai\AiServiceClient;
use App\Domain\Notulensi\Ai\AiTokenIssuer;
use App\Domain\Notulensi\Pdf\PdfRenderer;
use App\Models\User;
use App\Support\Pdf\DomPdfRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // bind, bukan singleton, agar konfigurasi yang berubah (tes) berlaku.
        $this->app->bind(AiServiceClient::class, fn (): AiServiceClient => AiServiceClient::fromConfig());
        $this->app->bind(AiTokenIssuer::class, fn (): AiTokenIssuer => AiTokenIssuer::fromConfig());
        $this->app->bind(PdfRenderer::class, DomPdfRenderer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureRateLimiting();

        // KNF-11: lazy loading (kueri N+1) ketahuan sebelum rilis. Di tes menjadi galat;
        // di pengembangan dan demo hanya dicatat agar halaman tidak gagal; produksi diam.
        Model::preventLazyLoading(! $this->app->isProduction());
        if (! $this->app->runningUnitTests()) {
            Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
                Log::warning('Lazy loading terdeteksi (KNF-11).', ['model' => $model::class, 'relation' => $relation]);
            });
        }
    }

    /**
     * Gate `admin` untuk grup rute routes/admin.php milik C (C6, KF-02).
     * Akun nonaktif tidak lolos meski perannya admin.
     */
    protected function configureAuthorization(): void
    {
        Gate::define('admin', fn (User $user): bool => $user->isAdmin() && $user->is_active);
    }

    /**
     * Limiter `verify` untuk grup rute routes/verify.php milik C (C8):
     * 30 permintaan per menit per IP.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('verify', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
        // API KF-17: per token, bukan per pengguna; tanpa token per IP.
        RateLimiter::for('api-minutes', fn (Request $request): Limit => Limit::perMinute(60)->by(
            ($token = $request->user()?->currentAccessToken()) instanceof PersonalAccessToken ? 'token:'.$token->id : 'ip:'.$request->ip(),
        ));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // Tanpa ->uncompromised(): aturan itu memanggil api.pwnedpasswords.com (batas waktu 30 detik)
        // setiap kali kata sandi disimpan. SINORA berjalan tanpa layanan pihak ketiga dan harus tetap
        // cepat saat offline atau di hosting yang memblokir koneksi keluar.
        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
            : null,
        );
    }
}
