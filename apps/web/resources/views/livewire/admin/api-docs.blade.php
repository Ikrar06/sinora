@php
    // Keterangan dari anotasi memakai `kode` gaya Markdown; tampilkan sebagai <code>.
    $kode = fn (string $teks): string => preg_replace('/`([^`]+)`/', '<code class="rounded bg-zinc-100 px-1 py-0.5 font-mono text-[0.85em] dark:bg-zinc-800">$1</code>', e($teks));
    $warnaMetode = fn (string $metode): string => match ($metode) {
        'GET' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300',
        'PATCH' => 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300',
        'DELETE' => 'bg-red-100 text-red-800 dark:bg-red-500/15 dark:text-red-300',
        default => 'bg-sky-100 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300',
    };
    $kotakKode = 'overflow-x-auto rounded-xl bg-zinc-950 p-4 font-mono text-[13px] leading-relaxed text-zinc-100 ring-1 ring-zinc-800';
    $judulParam = ['url' => 'Parameter alamat', 'query' => 'Parameter kueri', 'body' => 'Isi permintaan (JSON)'];
@endphp

<section class="w-full space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="max-w-[70ch] space-y-1">
            <flux:heading size="xl" level="1">Dokumentasi API</flux:heading>
            <flux:text>API untuk sistem lain, misalnya SIGAP: mencari rapat, mengambil jalannya rapat dan rincian notula, mengunduh PDF bertanda tangan, serta membuat, mengubah, dan membatalkan rapat dari undangan.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button size="sm" icon="arrow-down-tray" :href="route('admin.api-tokens.docs.download', 'openapi.yaml')" data-test="unduh-openapi">OpenAPI</flux:button>
            <flux:button size="sm" icon="arrow-down-tray" :href="route('admin.api-tokens.docs.download', 'collection.json')" data-test="unduh-postman">Koleksi Postman</flux:button>
            <flux:button size="sm" variant="primary" icon="key" :href="route('admin.api-tokens')" wire:navigate>Token API</flux:button>
        </div>
    </div>

    {{-- Mulai cepat --}}
    <ol class="grid overflow-hidden rounded-xl border border-zinc-200 md:grid-cols-3 dark:border-zinc-700">
        @foreach ([
            ['Buat token', 'Di halaman Token API, buat token untuk sistem pemanggil. Centang Boleh membuat dan mengubah rapat bila sistem itu juga mengirim undangan. Token hanya tampil sekali; uji dengan Cek token.'],
            ['Cari rapat', 'Panggil daftar rapat untuk mendapat ID rapat dan status notulanya. Untuk sinkronisasi berkala, kirim waktu panggilan terakhir sebagai diperbarui_sejak.'],
            ['Ambil notula', 'Bila notula.tersedia bernilai true, ambil jalannya rapat dan rinciannya. Setelah terbit, unduh juga PDF bertanda tangannya.'],
        ] as $i => [$judul, $isi])
            <li class="flex gap-3 border-zinc-200 p-4 not-first:border-t md:not-first:border-t-0 md:not-first:border-s dark:border-zinc-700">
                <span aria-hidden="true" class="flex size-7 shrink-0 items-center justify-center rounded-full bg-accent text-xs font-semibold text-accent-foreground">{{ $i + 1 }}</span>
                <div class="space-y-1">
                    <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $judul }}</p>
                    <p class="text-sm text-pretty text-zinc-600 dark:text-zinc-400">{{ $isi }}</p>
                </div>
            </li>
        @endforeach
    </ol>

    {{-- Ketentuan umum --}}
    <dl class="grid gap-x-6 gap-y-4 rounded-xl border border-zinc-200 p-5 text-sm sm:grid-cols-2 xl:grid-cols-4 dark:border-zinc-700">
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Alamat dasar</dt>
            <dd class="font-mono break-all text-zinc-900 dark:text-white" data-test="alamat-dasar">{{ $baseUrl }}</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Autentikasi</dt>
            <dd class="text-zinc-900 dark:text-white">Header <code class="font-mono">Authorization: Bearer</code> diikuti token. Membaca butuh <code class="font-mono">{{ \App\Livewire\Admin\ApiTokenIndex::ABILITY }}</code>; membuat, mengubah, dan menghapus rapat butuh <code class="font-mono">{{ \App\Livewire\Admin\ApiTokenIndex::WRITE_ABILITY }}</code>.</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Batas</dt>
            <dd class="text-zinc-900 dark:text-white">60 permintaan per menit per token; lebih dari itu dijawab 429.</dd>
        </div>
        <div>
            <dt class="text-zinc-500 dark:text-zinc-400">Format</dt>
            <dd class="text-zinc-900 dark:text-white">JSON UTF-8; waktu ISO 8601 zona WITA. Galat berisi <code class="font-mono">message</code>, dan 422 juga <code class="font-mono">errors</code> per kolom.</dd>
        </div>
    </dl>

    {{-- Endpoint: tiap endpoint laci buka-tutup; alamat #jangkar membuka lacinya. --}}
    <div
        class="space-y-3"
        x-data="{
            terbuka: 0,
            hitung() { this.terbuka = this.$root.querySelectorAll('details[open]').length },
            setSemua(buka) { this.$root.querySelectorAll('details').forEach((d) => (d.open = buka)) },
            dariHash() {
                const laci = location.hash ? document.getElementById(decodeURIComponent(location.hash.slice(1))) : null
                if (laci && laci.tagName === 'DETAILS' && this.$root.contains(laci)) {
                    laci.open = true
                    this.$nextTick(() => laci.scrollIntoView({ block: 'start' }))
                }
            },
        }"
        x-init="dariHash(); hitung()"
        x-on:hashchange.window="dariHash()"
        x-on:toggle.capture="hitung()"
    >
        <div class="flex flex-wrap items-end justify-between gap-2">
            <flux:heading size="lg" level="2">Endpoint</flux:heading>
            <flux:button size="sm" variant="ghost" x-on:click="setSemua(terbuka < {{ count($endpoints) }})" data-test="buka-semua">
                <span x-text="terbuka < {{ count($endpoints) }} ? 'Buka semua' : 'Tutup semua'">Buka semua</span>
            </flux:button>
        </div>

        @foreach ($endpoints as $i => ['doc' => $doc, 'examples' => $contoh])
            <details id="{{ $doc->anchor() }}" class="group scroll-mt-6 overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="endpoint-{{ $doc->anchor() }}">
                <summary class="flex cursor-pointer list-none flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 text-sm transition-colors select-none hover:bg-zinc-50 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent group-open:bg-zinc-50 dark:hover:bg-zinc-800/60 dark:group-open:bg-zinc-800/40 [&::-webkit-details-marker]:hidden" data-test="laci-{{ $doc->anchor() }}">
                    <span class="w-14 shrink-0 rounded-md py-0.5 text-center font-mono text-xs font-semibold {{ $warnaMetode($doc->method) }}">{{ $doc->method }}</span>
                    {{-- Patah baris hanya setelah garis miring, bukan di tengah kata. --}}
                    <code class="font-mono text-zinc-900 dark:text-white" data-test="jalur-api">{!! str_replace('/', '/<wbr>', e($doc->path)) !!}</code>
                    <span class="font-medium text-zinc-600 dark:text-zinc-300">{{ $doc->summary() }}</span>
                    <span class="ms-auto flex items-center gap-2">
                        @if ($doc->method !== 'GET')
                            <flux:badge size="sm" color="amber">{{ $doc->ability }}</flux:badge>
                        @endif
                        <flux:icon.chevron-down variant="micro" class="text-zinc-400 transition-transform duration-200 group-open:rotate-180 motion-reduce:transition-none" />
                    </span>
                </summary>

                <div class="space-y-6 border-t border-zinc-200 p-5 dark:border-zinc-700">
                    <div class="space-y-2">
                        <flux:text class="max-w-[80ch] text-pretty">{!! $kode($doc->description()) !!}</flux:text>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">Kemampuan token: <code class="font-mono">{{ $doc->ability }}</code></p>
                    </div>

                    {{-- Parameter --}}
                    @foreach (['url', 'query', 'body'] as $jenis)
                        @php($params = $doc->params($jenis))
                        @if ($params !== [])
                            <div class="space-y-2">
                                <flux:heading size="sm" level="3">{{ $judulParam[$jenis] }}</flux:heading>
                                <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                                    <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                                        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                            @foreach ($params as $param)
                                                <tr>
                                                    <td class="w-[32%] px-4 py-2.5 align-top">
                                                        <code class="font-mono text-[13px] break-all text-zinc-900 dark:text-white">{{ $param['name'] }}</code>
                                                        <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $param['type'] }}@if ($param['required']), <span class="font-medium text-accent-content">wajib</span>@endif</span>
                                                    </td>
                                                    <td class="px-4 py-2.5 text-pretty text-zinc-700 dark:text-zinc-300">
                                                        {!! $kode($param['description']) !!}
                                                        @if ($param['example'] !== null)
                                                            <span class="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">Contoh: <code class="font-mono break-all">{{ $param['example'] }}</code></span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    @endforeach

                    {{-- Contoh permintaan --}}
                    <div class="space-y-2" x-data="{ bahasa: 'curl' }">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <flux:heading size="sm" level="3">Contoh permintaan</flux:heading>
                            <div class="inline-flex rounded-lg border border-zinc-200 p-0.5 text-sm dark:border-zinc-700" role="tablist" aria-label="Bahasa contoh">
                                @foreach (['curl' => 'curl', 'php' => 'PHP (Laravel)'] as $kunci => $label)
                                    <button type="button" role="tab" x-on:click="bahasa = '{{ $kunci }}'" :aria-selected="bahasa === '{{ $kunci }}'"
                                        :class="bahasa === '{{ $kunci }}' ? 'bg-zinc-100 font-medium text-zinc-900 dark:bg-zinc-700 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
                                        class="rounded-md px-3 py-1">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                        @foreach ($contoh as $kunci => $isi)
                            <div x-show="bahasa === '{{ $kunci }}'" @if ($kunci !== 'curl') x-cloak @endif class="relative" data-test="contoh-{{ $kunci }}">
                                <pre x-ref="kode_{{ $i }}_{{ $kunci }}" class="{{ $kotakKode }} pe-24">{{ $isi }}</pre>
                                {{-- Blok kode selalu gelap, jadi tombolnya diberi warna sendiri agar terbaca di mode terang. --}}
                                <button type="button" class="absolute top-3 end-3 inline-flex items-center gap-1.5 rounded-md bg-white/10 px-2.5 py-1 text-xs font-medium text-zinc-100 ring-1 ring-white/15 transition-colors hover:bg-white/20"
                                    x-on:click="navigator.clipboard.writeText($refs.kode_{{ $i }}_{{ $kunci }}.innerText).then(() => $flux.toast({ text: 'Contoh disalin.', variant: 'success' }))">
                                    <flux:icon.clipboard-document variant="micro" /> Salin
                                </button>
                            </div>
                        @endforeach
                        <flux:text class="text-sm">Ganti <code class="font-mono">TOKEN_ANDA</code> dengan token dari halaman Token API.</flux:text>
                    </div>

                    {{-- Respons --}}
                    @php($sukses = $doc->successExample())
                    @php($kolom = $doc->fields())
                    @if ($sukses !== null || $kolom !== [])
                        <div class="grid gap-6 {{ $kolom !== [] && $sukses !== null ? 'xl:grid-cols-2' : '' }}">
                            @if ($kolom !== [])
                                <div class="space-y-2">
                                    <flux:heading size="sm" level="3">Kolom respons</flux:heading>
                                    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                                        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                                            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                                @foreach ($kolom as $field)
                                                    <tr>
                                                        <td class="w-[42%] px-4 py-2.5 align-top">
                                                            <code class="font-mono text-[13px] break-all text-zinc-900 dark:text-white">{{ $field['name'] }}</code>
                                                            <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ $field['type'] }}</span>
                                                        </td>
                                                        <td class="px-4 py-2.5 text-pretty text-zinc-700 dark:text-zinc-300">{!! $kode($field['description']) !!}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif
                            @if ($sukses !== null)
                                <div class="space-y-2">
                                    <flux:heading size="sm" level="3">Contoh respons {{ $sukses['status'] }}</flux:heading>
                                    <pre class="{{ $kotakKode }} max-h-[40rem] overflow-auto whitespace-pre-wrap break-words" data-test="contoh-respons">{{ str_replace(\App\Support\ApiDocumentation::PLACEHOLDER_URL, $baseUrl, \App\Support\ApiDocumentation::prettyJson($sukses['body'])) }}</pre>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Kode status --}}
                    <div class="space-y-2">
                        <flux:heading size="sm" level="3">Kode status</flux:heading>
                        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                    @foreach ($doc->responses() as $response)
                                        <tr data-test="status-{{ $doc->anchor() }}-{{ $response['status'] }}">
                                            <td class="w-20 px-4 py-2.5 align-top">
                                                <span class="rounded-md px-2 py-0.5 font-mono text-xs font-semibold {{ $response['status'] < 300 ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' }}">{{ $response['status'] }}</span>
                                            </td>
                                            <td class="px-4 py-2.5 align-top text-zinc-700 dark:text-zinc-300">{{ $response['scenario'] }}</td>
                                            <td class="px-4 py-2.5 align-top font-mono text-[13px] text-zinc-600 dark:text-zinc-400">{{ $response['body']['message'] ?? '' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </details>
        @endforeach
    </div>

    <flux:callout icon="shield-check" heading="Simpan token di server">
        <flux:callout.text>
            Token memberi akses ke rapat dan notula. Simpan di sisi server sistem pemanggil, jangan di kode peramban atau aplikasi ponsel.
            Setiap pemanggilan tercatat di log aktivitas. Bila token bocor, cabut di halaman Token API lalu buat token baru.
        </flux:callout.text>
    </flux:callout>
</section>
