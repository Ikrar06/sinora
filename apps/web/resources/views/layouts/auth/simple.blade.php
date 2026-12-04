@php($instansi = \App\Support\Settings::get('instansi.nama'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-zinc-50 antialiased dark:bg-zinc-950">
        <div class="grid min-h-svh lg:grid-cols-2">
            {{-- Panel merek (layar lebar). --}}
            <aside class="relative hidden overflow-hidden bg-linear-to-br from-maroon-700 via-maroon-800 to-maroon-950 p-10 text-white lg:flex lg:flex-col lg:justify-between">
                <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-24 size-96 rounded-full bg-white/5"></div>
                <div aria-hidden="true" class="pointer-events-none absolute -bottom-32 -left-16 size-80 rounded-full bg-maroon-400/10"></div>

                <a href="{{ route('home') }}" class="relative flex items-center gap-3" wire:navigate>
                    <span class="flex size-11 items-center justify-center rounded-xl bg-white/15 ring-1 ring-white/20">
                        <x-app-logo-icon class="size-7 fill-current text-white" />
                    </span>
                    <span>
                        <span class="block text-lg font-semibold tracking-wide">SINORA</span>
                        <span class="block text-sm text-maroon-100">Sistem Notulensi Rapat Otomatis</span>
                    </span>
                </a>

                <div class="relative max-w-md space-y-6">
                    <p class="text-3xl font-semibold leading-tight">Dari rekaman rapat menjadi notula bertanda tangan.</p>
                    <ul class="space-y-3 text-maroon-50">
                        <li class="flex gap-3"><flux:icon.microphone class="size-5 shrink-0 text-maroon-200" /> Rekam langsung atau unggah rekaman rapat</li>
                        <li class="flex gap-3"><flux:icon.document-text class="size-5 shrink-0 text-maroon-200" /> Draf Jalannya Rapat tersusun otomatis, setiap paragraf dengan bukti transkrip</li>
                        <li class="flex gap-3"><flux:icon.check-badge class="size-5 shrink-0 text-maroon-200" /> Tanda tangan dan PDF yang dapat diverifikasi lewat kode QR</li>
                    </ul>
                </div>

                <p class="relative text-sm text-maroon-100/80">
                    @if (filled($instansi)){{ $instansi }} · @endif Pemrosesan AI berjalan di server instansi.
                </p>
            </aside>

            {{-- Formulir. --}}
            <main class="flex items-center justify-center p-6 md:p-10">
                <div class="w-full max-w-sm space-y-6">
                    <a href="{{ route('home') }}" class="flex flex-col items-center gap-2 font-medium lg:hidden" wire:navigate>
                        <span class="flex size-11 items-center justify-center rounded-xl bg-accent text-accent-foreground">
                            <x-app-logo-icon class="size-7 fill-current" />
                        </span>
                        <span class="text-sm font-semibold tracking-wide">SINORA</span>
                    </a>
                    <div class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8 dark:border-zinc-800 dark:bg-zinc-900">
                        <div class="flex flex-col gap-6">
                            {{ $slot }}
                        </div>
                    </div>
                </div>
            </main>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
