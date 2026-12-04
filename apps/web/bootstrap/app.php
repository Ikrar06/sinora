<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Support\TrustedHosts;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            // Berkas rute milik C, didaftarkan sekali di sini oleh A
            // (ROLE_A_WEB.md A7 M0, tabel B2). C cukup mengisi berkasnya.

            // Modul admin (C6): /admin, hanya administrator aktif.
            Route::middleware(['web', 'auth', 'can:admin'])
                ->prefix('admin')
                ->name('admin.')
                ->group(__DIR__.'/../routes/admin.php');

            // Verifikasi dokumen publik (C8): tanpa login, 30 permintaan/menit per IP.
            Route::middleware(['web', 'throttle:verify'])
                ->group(__DIR__.'/../routes/verify.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Proksi tepercaya dari config/trustedproxy.php (TRUSTED_PROXIES), bukan '*':
        // tanpa proksi, X-Forwarded-For dari klien tidak boleh mengubah IP.

        // Host tepercaya: host APP_URL beserta subdomainnya + TRUSTED_HOSTS (cegah peracunan Host).
        $middleware->trustHosts(at: fn (): array => TrustedHosts::patterns(config('sinora.trusted_hosts')));

        $middleware->web(append: [
            EnsureUserIsActive::class,
        ]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'abilities' => CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
