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
