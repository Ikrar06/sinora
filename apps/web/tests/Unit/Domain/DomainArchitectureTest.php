<?php

/*
 * ROLE_A_WEB.md A6.9: modul notulensi harus bisa dipindah ke SIGAP, jadi
 * logika domain tidak bergantung pada Livewire, view, atau lapisan HTTP.
 * Pengecualian: `App\Domain\Notulensi\Ai` memanggil layanan AI lewat klien
 * HTTP Laravel, tetapi tetap tidak boleh memakai lapisan HTTP masuk.
 */

arch('domain tidak bergantung pada Livewire, view, atau HTTP')
    ->expect('App\Domain')
    ->not->toUse([
        'Livewire',
        'Illuminate\Http',
        'Illuminate\Routing',
        'Illuminate\View',
        'Illuminate\Support\Facades\View',
        'Illuminate\Support\Facades\Request',
        'Illuminate\Support\Facades\Route',
        'view',
        'request',
    ])
    ->ignoring('App\Domain\Notulensi\Ai');

arch('klien AI hanya memakai klien HTTP, bukan lapisan HTTP masuk')
    ->expect('App\Domain\Notulensi\Ai')
    ->not->toUse([
        'Livewire',
        'Illuminate\Http\Request',
        'Illuminate\Http\Response',
        'Illuminate\Http\JsonResponse',
        'Illuminate\Http\RedirectResponse',
        'Illuminate\Routing',
        'Illuminate\View',
        'Illuminate\Support\Facades\View',
        'Illuminate\Support\Facades\Request',
        'Illuminate\Support\Facades\Route',
        'view',
        'request',
    ]);
