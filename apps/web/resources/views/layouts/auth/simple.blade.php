@php($instansi = \App\Support\Settings::get('instansi.nama'))
@php($latar = collect(['webp', 'jpg', 'png'])->map(fn ($e) => "images/login-latar.$e")->first(fn ($f) => is_file(public_path($f))))
@php($latar = $latar ? '/'.$latar : null)
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
        <style>
            @media (prefers-reduced-motion: no-preference) {
                .gelombang { animation: gelombang 1.6s cubic-bezier(0.22, 1, 0.36, 1) infinite alternate; transform-origin: center; }
            }
            @keyframes gelombang { from { transform: scaleY(0.55); } to { transform: scaleY(1); } }
        </style>
    </head>
    <body class="min-h-screen bg-zinc-100 antialiased dark:bg-zinc-950">
        <div class="flex min-h-svh items-center justify-center p-3 sm:p-6 lg:p-10">
            <div class="grid w-full max-w-6xl overflow-hidden rounded-3xl bg-white p-2 shadow-xl shadow-zinc-900/5 ring-1 ring-zinc-200 lg:grid-cols-[1.05fr_1fr] dark:bg-zinc-900 dark:shadow-black/40 dark:ring-zinc-800">

                {{-- Panel visual (layar lebar): gambar latar bertema ikon (public/images/login-latar.jpg) dengan
                     tagline; tanpa gambar, jatuh ke gradasi bg-sinora. Dekoratif kecuali teksnya. --}}
                <aside class="relative hidden min-h-[640px] flex-col overflow-hidden rounded-[1.25rem] bg-sinora p-10 text-white lg:flex" aria-label="Tentang SINORA">
                    @if ($latar)
                        <img src="{{ $latar }}" alt="" aria-hidden="true" class="pointer-events-none absolute inset-0 size-full object-cover" fetchpriority="high">
                    @else
                        <div aria-hidden="true" class="pointer-events-none absolute -end-24 -top-24 size-96 rounded-full bg-[#ff6a6f]/20 blur-3xl"></div>
                        <div aria-hidden="true" class="pointer-events-none absolute inset-x-10 top-1/2 flex h-40 -translate-y-1/2 items-center justify-center gap-2 opacity-25">
                            @foreach ([20, 45, 70, 40, 90, 60, 100, 55, 80, 35, 65, 95, 50, 75, 30, 60, 40, 20] as $tinggi)
                                <span class="gelombang w-2 rounded-full bg-white" style="height: {{ $tinggi }}%; animation-delay: {{ $loop->index * 80 }}ms"></span>
                            @endforeach
                        </div>
                    @endif
                    {{-- Gelap di atas dan bawah agar logo dan tagline selalu terbaca di atas gambar apa pun. --}}
                    <div aria-hidden="true" class="pointer-events-none absolute inset-0 bg-gradient-to-b from-black/45 via-transparent to-black/75"></div>
                    <div aria-hidden="true" class="pointer-events-none absolute inset-0 rounded-[1.25rem] ring-1 ring-inset ring-white/10"></div>

                    <div class="relative flex items-center justify-between gap-4">
                        <a href="{{ route('home') }}" class="flex items-center gap-3" wire:navigate>
                            <x-app-logo-icon decorative class="size-11 drop-shadow-[0_6px_18px_rgb(255_106_111/0.35)]" />
                            <span class="text-lg font-semibold tracking-wide">SINORA</span>
                        </a>
                        @if (filled($instansi))
                            <span class="kaca rounded-full px-3.5 py-1.5 text-xs font-medium text-white/90">{{ \Illuminate\Support\Str::before($instansi, ' Kota') ?: $instansi }}</span>
                        @endif
                    </div>

                    <div class="relative mt-auto space-y-4">
                        <p class="text-4xl font-semibold leading-[1.1] tracking-tight text-balance teks-glow">Notula rapat,<br>tersusun dari rekaman.</p>
                        <p class="max-w-md text-[15px] leading-relaxed text-white/80 text-pretty">
                            Rekam rapat, tinjau draf yang setiap paragrafnya menunjuk transkrip, lalu terbitkan PDF bertanda tangan yang dapat diverifikasi.
                        </p>
                    </div>
                </aside>

                {{-- Formulir. --}}
                <main class="flex flex-col px-5 py-10 sm:px-10 lg:px-14">
                    <div class="flex flex-1 items-center justify-center">
                        <div class="w-full max-w-md">
                            <a href="{{ route('home') }}" class="mb-8 flex items-center justify-center gap-2.5 font-medium lg:hidden" wire:navigate>
                                <x-app-logo-icon decorative class="size-11 drop-shadow-[0_6px_18px_rgb(166_64_64/0.35)]" />
                                <span class="text-base font-semibold tracking-wide">SINORA</span>
                            </a>
                            <div class="flex flex-col gap-6">
                                {{ $slot }}
                            </div>
                        </div>
                    </div>
                    <footer class="mt-10 flex flex-wrap items-center justify-between gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                        <span>{{ filled($instansi) ? $instansi : 'SINORA' }}</span>
                        <span>&copy; {{ now()->year }}</span>
                    </footer>
                </main>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <x-dialog-konfirmasi />

        @fluxScripts
    </body>
</html>
