<?php

namespace App\Providers;

use App\Domain\Notulensi\Ai\AiServiceClient;
use App\Domain\Notulensi\Ai\AiTokenIssuer;
use App\Domain\Notulensi\Pdf\PdfRenderer;
use App\Models\User;
use App\Support\Pdf\DomPdfRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
