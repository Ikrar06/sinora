@php($instansi = \App\Support\Settings::get('instansi.nama'))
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

                {{-- Panel produk (layar lebar): cuplikan antarmuka SINORA yang disusun berlapis, sebagai ilustrasi alur
                     kerja. aria-hidden karena isinya contoh, bukan data. --}}
                <aside class="relative hidden min-h-[640px] flex-col overflow-hidden rounded-[1.25rem] bg-maroon-700 p-10 text-white lg:flex" aria-label="Tentang SINORA">
                    {{-- Ornamen tipis di sudut: garis vertikal dan grid titik. --}}
                    <div aria-hidden="true" class="pointer-events-none absolute end-8 top-8 grid grid-cols-4 gap-1.5 opacity-40">
                        @for ($i = 0; $i < 12; $i++)
                            <span class="h-4 w-0.5 rounded-full bg-white/70"></span>
                        @endfor
                    </div>
                    <div aria-hidden="true" class="pointer-events-none absolute bottom-8 start-8 grid grid-cols-5 gap-2.5 opacity-30">
                        @for ($i = 0; $i < 20; $i++)
                            <span class="size-1 rounded-full bg-white"></span>
                        @endfor
                    </div>
                    <div aria-hidden="true" class="pointer-events-none absolute -end-24 -top-24 size-80 rounded-full bg-maroon-600/50"></div>
                    <div aria-hidden="true" class="pointer-events-none absolute -bottom-28 -start-20 size-72 rounded-full bg-maroon-900/50"></div>

                    <a href="{{ route('home') }}" class="relative flex items-center gap-3" wire:navigate>
                        <span class="flex size-10 items-center justify-center rounded-xl bg-white text-maroon-700 shadow-sm">
                            <x-app-logo-icon decorative class="size-6 fill-current" />
                        </span>
                        <span class="text-lg font-semibold tracking-wide">SINORA</span>
                    </a>

                    {{-- Komposisi cuplikan produk. --}}
                    <div aria-hidden="true" class="relative mx-auto mt-8 h-[330px] w-full max-w-[460px] select-none">
                        {{-- Kartu utama: draf Jalannya Rapat. --}}
                        <div class="absolute start-6 end-14 top-14 rounded-2xl bg-white p-5 text-zinc-800 shadow-2xl shadow-maroon-950/40">
                            <div class="flex items-center gap-2">
                                <span class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500">Jalannya Rapat</span>
                                <span class="rounded-full bg-sky-50 px-2 py-0.5 text-[10px] font-semibold text-sky-700">Draf siap</span>
                            </div>
                            <ol class="mt-3 space-y-2.5 text-[11.5px] leading-snug">
                                <li class="flex gap-2.5">
                                    <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-maroon-50 text-[10px] font-semibold text-maroon-700">1</span>
                                    <span>Rapat dibuka oleh Kepala Badan dengan agenda verifikasi berkas inovasi daerah.</span>
                                </li>
                                <li class="flex gap-2.5">
                                    <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-maroon-50 text-[10px] font-semibold text-maroon-700">2</span>
                                    <span>Peserta menyepakati batas pengumpulan berkas hari Jumat.</span>
                                </li>
                                <li class="flex gap-2.5">
                                    <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-maroon-50 text-[10px] font-semibold text-maroon-700">3</span>
                                    <span>Bidang terkait menindaklanjuti berkas yang belum lengkap.</span>
                                </li>
                            </ol>
                            <div class="mt-3 flex justify-end gap-1.5 text-[10px]">
                                <span class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono tabular-nums text-zinc-600">12:04</span>
                                <span class="rounded border border-zinc-200 px-1.5 py-0.5 text-zinc-600">Keputusan</span>
                            </div>
                        </div>

                        {{-- Kartu kanan atas: transkripsi berjalan. --}}
                        <div class="absolute end-0 top-0 w-48 rounded-xl bg-white p-3 text-zinc-800 shadow-xl shadow-maroon-950/40">
                            <div class="flex items-center gap-2">
                                <span class="flex size-6 items-center justify-center rounded-full bg-maroon-50 text-maroon-700"><flux:icon.microphone variant="micro" class="size-3.5" /></span>
                                <span class="text-[11px] font-semibold">Mentranskripsi</span>
                                <span class="ms-auto text-[10px] tabular-nums text-zinc-500">62%</span>
                            </div>
                            <div class="mt-2.5 flex h-7 items-center gap-[3px]">
                                @foreach ([30, 55, 80, 45, 95, 60, 35, 70, 90, 50, 25, 65, 85, 40, 75, 55, 30, 60] as $tinggi)
                                    <span class="gelombang w-[3px] rounded-full {{ $loop->index < 11 ? 'bg-maroon-600' : 'bg-zinc-300' }}" style="height: {{ $tinggi }}%; animation-delay: {{ $loop->index * 70 }}ms"></span>
                                @endforeach
                            </div>
                        </div>

                        {{-- Kartu kiri bawah: notula final. --}}
                        <div class="absolute start-0 bottom-0 w-52 rounded-xl bg-white p-3.5 text-zinc-800 shadow-xl shadow-maroon-950/40">
                            <div class="flex items-center gap-2.5">
                                <span class="flex size-8 items-center justify-center rounded-full bg-emerald-50 text-emerald-600"><flux:icon.check variant="micro" /></span>
                                <span>
                                    <span class="block text-[11px] font-semibold">Notula ditandatangani</span>
                                    <span class="block text-[10px] text-zinc-500">PDF terbit dengan kode QR</span>
                                </span>
                            </div>
                            <div class="mt-2.5 flex items-center justify-between border-t border-zinc-100 pt-2 text-[10px]">
                                <span class="font-mono tabular-nums text-zinc-500">NTL-000002</span>
                                <span class="font-medium text-emerald-700">Terverifikasi</span>
                            </div>
                        </div>
                    </div>

                    <div class="relative mt-auto space-y-3 pt-10 text-center">
                        <p class="text-3xl font-semibold leading-tight tracking-tight text-balance">Notula rapat, tersusun dari rekaman.</p>
                        <p class="mx-auto max-w-sm text-sm leading-relaxed text-maroon-100 text-pretty">
                            Rekam rapat, tinjau draf yang setiap paragrafnya menunjuk transkrip, lalu terbitkan PDF bertanda tangan yang dapat diverifikasi.
                        </p>
                    </div>
                </aside>

                {{-- Formulir. --}}
                <main class="flex flex-col px-5 py-10 sm:px-10 lg:px-14">
                    <div class="flex flex-1 items-center justify-center">
                        <div class="w-full max-w-sm">
                            <a href="{{ route('home') }}" class="mb-8 flex items-center justify-center gap-2.5 font-medium lg:hidden" wire:navigate>
                                <span class="flex size-10 items-center justify-center rounded-xl bg-accent text-accent-foreground shadow-sm">
                                    <x-app-logo-icon decorative class="size-6 fill-current" />
                                </span>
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

        @fluxScripts
    </body>
</html>
