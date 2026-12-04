<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sinora:ai-sinkron')->everyMinute()->withoutOverlapping(10);

// Shared hosting tanpa pekerja antrean yang terus hidup (ADR-003): cron
// menjalankan schedule:run tiap menit, lalu antrean (mis. ProcessRecording)
// dikosongkan di sini.
Schedule::command('queue:work', ['--stop-when-empty', '--max-time' => 50])->everyMinute()->withoutOverlapping(5);

// Retensi audio (C5.6, KNF-07): hapus audio rapat final yang melewati retensi.audio_hari.
Schedule::command('sinora:purge-recordings')->dailyAt('02:00')->withoutOverlapping(30);
