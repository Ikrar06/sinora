<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Str;

/**
 * Log audit aktivitas masuk (KNF-08): berhasil, gagal, dan keluar. Kata sandi tidak
 * pernah dicatat; untuk percobaan gagal hanya email yang diketik. Didaftarkan lewat event discovery Laravel.
 */
class RecordAuthActivity
{
    public function handleLogin(Login $event): void
    {
        $this->log('login', 'Masuk', $event->user instanceof User ? $event->user : null, []);
    }

    public function handleFailed(Failed $event): void
    {
        $this->log('login_failed', 'Gagal masuk', $event->user instanceof User ? $event->user : null, [
            'email' => Str::limit(mb_strtolower(trim((string) ($event->credentials['email'] ?? ''))), 255, ''),
        ]);
    }

    public function handleLogout(Logout $event): void
    {
        $this->log('logout', 'Keluar', $event->user instanceof User ? $event->user : null, []);
    }

    /**
     * @param  array<string, string>  $properties
     */
    private function log(string $event, string $description, ?User $user, array $properties): void
    {
        $request = request();

        $activity = activity('auth')
            ->event($event)
            ->withProperties($properties + [
                'ip' => (string) $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            ]);

        if ($user !== null) {
            $activity->causedBy($user)->performedOn($user);
        }

        $activity->log($description);
    }
}
