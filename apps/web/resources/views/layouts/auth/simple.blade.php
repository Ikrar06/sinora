@php($instansi = \App\Support\Settings::get('instansi.nama'))
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-maroon-50/60 antialiased dark:bg-zinc-950">
        <div class="flex min-h-svh items-center justify-center p-3 sm:p-6 lg:p-10">
            <div class="grid w-full max-w-6xl overflow-hidden rounded-[2rem] bg-white p-2 shadow-2xl shadow-maroon-900/10 ring-1 ring-zinc-200/70 lg:grid-cols-[1.05fr_1fr] dark:bg-zinc-900 dark:shadow-black/40 dark:ring-zinc-800">

                {{-- Panel merek: gradien mesh maroon, kartu langkah, dan kartu contoh hasil (layar lebar). --}}
                <aside class="relative hidden min-h-[640px] overflow-hidden rounded-[1.6rem] bg-maroon-800 p-10 text-white lg:flex lg:flex-col">
                    <div aria-hidden="true" class="pointer-events-none absolute inset-0">
                        <div class="absolute -left-24 -top-24 size-[28rem] rounded-full bg-maroon-500/70 blur-3xl"></div>
                        <div class="absolute -right-32 top-32 size-[26rem] rounded-full bg-red-500/40 blur-3xl"></div>
                        <div class="absolute -bottom-40 left-10 size-[30rem] rounded-full bg-maroon-950/80 blur-3xl"></div>
                        <div class="absolute bottom-24 right-6 size-64 rounded-full bg-amber-400/20 blur-3xl"></div>
                        <div class="absolute inset-0 bg-[radial-gradient(circle_at_1px_1px,rgba(255,255,255,0.12)_1px,transparent_0)] bg-[size:22px_22px] opacity-40"></div>
                    </div>

                    <a href="{{ route('home') }}" class="relative flex items-center gap-3" wire:navigate>
                        <span class="flex size-10 items-center justify-center rounded-xl bg-white/15 ring-1 ring-white/25 backdrop-blur">
                            <x-app-logo-icon class="size-6 fill-current text-white" />
                        </span>
                        <span class="text-lg font-semibold tracking-wide">SINORA</span>
                    </a>

                    {{-- Kartu contoh hasil: gambaran draf notula yang siap (ilustrasi, bukan data). --}}
                    <div aria-hidden="true" class="relative mt-10 ms-auto w-72 rotate-1 rounded-2xl bg-white/95 p-4 text-zinc-800 shadow-2xl shadow-maroon-950/40">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-zinc-900">Rapat Koordinasi Inovasi</span>
                            <span class="rounded-full bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700">Draf siap</span>
                        </div>
                        <div class="mt-3 space-y-2">
                            @foreach (['w-full', 'w-11/12', 'w-4/5'] as $lebar)
                                <div class="flex gap-2">
                                    <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-maroon-50 text-[10px] font-semibold text-maroon-700">{{ $loop->iteration }}</span>
                                    <span class="mt-1.5 h-2 {{ $lebar }} rounded-full bg-zinc-200"></span>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-3 flex items-center gap-2 border-t border-zinc-100 pt-3 text-[11px] text-zinc-500">
                            <flux:icon.microphone variant="micro" class="text-maroon-600" /> Rapat 60 menit selesai ±19 menit
                        </div>
                    </div>
                    <div aria-hidden="true" class="relative -mt-6 mb-8 w-52 -rotate-2 rounded-2xl bg-white/90 p-3 text-xs text-zinc-700 shadow-xl shadow-maroon-950/30">
                        <div class="flex items-center gap-2">
                            <span class="flex size-7 items-center justify-center rounded-full bg-emerald-100 text-emerald-700"><flux:icon.check variant="micro" /></span>
                            <span><span class="block font-semibold text-zinc-900">PDF terverifikasi</span>Kode QR & SHA-256</span>
                        </div>
                    </div>

                    <div class="relative mt-auto space-y-5">
                        <span class="inline-flex items-center gap-2 rounded-full bg-white/15 px-3 py-1 text-xs font-medium ring-1 ring-white/20 backdrop-blur">
                            <span class="size-1.5 rounded-full bg-emerald-300"></span> Sistem Notulensi Rapat Otomatis
                        </span>
                        <h2 class="max-w-md text-4xl font-semibold leading-tight tracking-tight">Dari rekaman rapat menjadi notula bertanda tangan.</h2>

                        <ol class="grid grid-cols-3 gap-3 text-sm">
                            @foreach ([['Rekam atau unggah rapat', 'microphone'], ['Tinjau draf dengan bukti', 'document-text'], ['Tanda tangan & terbitkan', 'check-badge']] as [$langkah, $ikon])
                                <li @class([
                                    'flex min-h-28 flex-col justify-between rounded-2xl p-3.5',
                                    'bg-white text-zinc-900 shadow-lg' => $loop->first,
                                    'bg-white/10 text-white/85 ring-1 ring-white/20 backdrop-blur' => ! $loop->first,
                                ])>
                                    <span @class([
                                        'flex size-7 items-center justify-center rounded-full text-xs font-semibold',
                                        'bg-maroon-700 text-white' => $loop->first,
                                        'ring-1 ring-white/50' => ! $loop->first,
                                    ])>{{ $loop->iteration }}</span>
                                    <span class="leading-snug">{{ $langkah }}</span>
                                </li>
                            @endforeach
                        </ol>

                        <div class="space-y-0.5 text-xs text-white/70">
                            @if (filled($instansi))<p class="font-medium text-white/85">{{ $instansi }}</p>@endif
                            <p>Pemrosesan AI berjalan di server instansi.</p>
                        </div>
                    </div>
                </aside>

                {{-- Formulir. --}}
                <main class="flex items-center justify-center px-5 py-10 sm:px-10 lg:px-14">
                    <div class="w-full max-w-sm">
                        <a href="{{ route('home') }}" class="mb-8 inline-flex items-center gap-2.5 font-medium" wire:navigate>
                            <span class="flex size-10 items-center justify-center rounded-xl bg-accent text-accent-foreground shadow-sm">
                                <x-app-logo-icon class="size-6 fill-current" />
                            </span>
                            <span class="text-sm font-semibold tracking-wide lg:hidden">SINORA</span>
                        </a>
                        <div class="flex flex-col gap-6">
                            {{ $slot }}
                        </div>
                    </div>
                </main>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
