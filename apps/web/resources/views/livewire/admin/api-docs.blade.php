@php
    // Keterangan dari anotasi memakai `kode` gaya Markdown; tampilkan sebagai <code>.
    $kode = fn (string $teks): string => preg_replace('/`([^`]+)`/', '<code class="rounded bg-zinc-100 px-1 py-0.5 font-mono text-[0.85em] dark:bg-zinc-800">$1</code>', e($teks));
    $curl = "curl -H \"Authorization: Bearer TOKEN_ANDA\" \\\n     -H \"Accept: application/json\" \\\n     {$endpoint}";
    $php = "\$respons = Http::withToken(env('SINORA_TOKEN'))\n    ->acceptJson()\n    ->get('{$endpoint}');\n\n\$teks = \$respons->json('jalannya_rapat.teks');";
@endphp

<section class="w-full space-y-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="max-w-[70ch] space-y-1">
            <flux:heading size="xl" level="1">Dokumentasi API</flux:heading>
            <flux:text>API baca-saja untuk sistem lain, misalnya SIGAP, yang mengambil jalannya rapat dan metadata notula dari SINORA ini.</flux:text>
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
            ['Buat token', 'Di halaman Token API, buat token untuk sistem pemanggil. Token hanya tampil sekali; simpan di server sistem itu.'],
            ['Salin ID rapat', 'ID rapat ada di alamat halaman rapat, setelah /meetings/. Contoh di halaman ini memakai rapat terbaru di SINORA.'],
            ['Panggil API', 'Kirim permintaan GET dengan header Authorization: Bearer diikuti token. Respons berupa JSON.'],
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

    {{-- Endpoint --}}
    <div class="space-y-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <div class="flex flex-wrap items-center gap-3">
            <span class="rounded-md bg-emerald-100 px-2 py-1 font-mono text-xs font-semibold text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300">GET</span>
            <code class="font-mono text-sm break-all text-zinc-900 dark:text-white" data-test="jalur-api">{{ \App\Support\ApiDocumentation::PATH }}</code>
        </div>
        <div class="space-y-1">
            <flux:heading size="lg" level="2">{{ $docs->summary() }}</flux:heading>
            <flux:text class="max-w-[75ch] text-pretty">{{ $docs->description() }}</flux:text>
        </div>
        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">Alamat dasar</dt>
                <dd class="font-mono break-all text-zinc-900 dark:text-white" data-test="alamat-dasar">{{ $baseUrl }}</dd>
            </div>
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">Autentikasi</dt>
                <dd class="text-zinc-900 dark:text-white">Bearer token, kemampuan <code class="font-mono">{{ \App\Livewire\Admin\ApiTokenIndex::ABILITY }}</code></dd>
            </div>
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">Batas</dt>
                <dd class="text-zinc-900 dark:text-white">60 permintaan per menit per token</dd>
            </div>
            <div>
                <dt class="text-zinc-500 dark:text-zinc-400">Parameter <code class="font-mono">meeting_id</code></dt>
                <dd class="text-zinc-900 dark:text-white">{{ $docs->meetingIdDescription() }}</dd>
            </div>
        </dl>
    </div>

    {{-- Contoh permintaan --}}
    <div class="space-y-3" x-data="{ bahasa: 'curl' }">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div class="space-y-1">
                <flux:heading size="lg" level="2">Contoh permintaan</flux:heading>
                <flux:text class="text-sm">Ganti <code class="font-mono">TOKEN_ANDA</code> dengan token dari halaman Token API.</flux:text>
            </div>
            <div class="inline-flex rounded-lg border border-zinc-200 p-0.5 text-sm dark:border-zinc-700" role="tablist" aria-label="Bahasa contoh">
                @foreach (['curl' => 'curl', 'php' => 'PHP (Laravel)'] as $kunci => $label)
                    <button type="button" role="tab" x-on:click="bahasa = '{{ $kunci }}'" :aria-selected="bahasa === '{{ $kunci }}'"
                        :class="bahasa === '{{ $kunci }}' ? 'bg-zinc-100 font-medium text-zinc-900 dark:bg-zinc-700 dark:text-white' : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
                        class="rounded-md px-3 py-1">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        @foreach (['curl' => $curl, 'php' => $php] as $kunci => $isi)
            <div x-show="bahasa === '{{ $kunci }}'" @if ($kunci !== 'curl') x-cloak @endif class="relative" data-test="contoh-{{ $kunci }}">
                <pre x-ref="kode_{{ $kunci }}" class="overflow-x-auto rounded-xl bg-zinc-950 p-4 pe-24 font-mono text-[13px] leading-relaxed text-zinc-100 ring-1 ring-zinc-800">{{ $isi }}</pre>
                {{-- Blok kode selalu gelap, jadi tombolnya diberi warna sendiri agar terbaca di mode terang. --}}
                <button type="button" class="absolute top-3 end-3 inline-flex items-center gap-1.5 rounded-md bg-white/10 px-2.5 py-1 text-xs font-medium text-zinc-100 ring-1 ring-white/15 transition-colors hover:bg-white/20"
                    x-on:click="navigator.clipboard.writeText($refs.kode_{{ $kunci }}.innerText).then(() => $flux.toast({ text: 'Contoh disalin.', variant: 'success' }))">
                    <flux:icon.clipboard-document variant="micro" /> Salin
                </button>
            </div>
        @endforeach
    </div>

    {{-- Kolom dan contoh respons --}}
    <div class="grid gap-6 xl:grid-cols-2">
        <div class="space-y-3">
            <flux:heading size="lg" level="2">Kolom respons</flux:heading>
            <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <thead class="bg-zinc-50 text-start text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                        <tr>
                            <th class="px-4 py-2.5 text-start font-medium">Kolom</th>
                            <th class="px-4 py-2.5 text-start font-medium">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($fields as $field)
                            <tr>
                                <td class="w-[45%] px-4 py-2.5 align-top">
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
        <div class="space-y-3">
            <flux:heading size="lg" level="2">Contoh respons 200</flux:heading>
            <pre class="max-h-[44rem] overflow-auto rounded-xl whitespace-pre-wrap break-words bg-zinc-950 p-4 font-mono text-[13px] leading-relaxed text-zinc-100 ring-1 ring-zinc-800" data-test="contoh-respons">{{ $docs->successExample() }}</pre>
        </div>
    </div>

    {{-- Kode status --}}
    <div class="space-y-3">
        <flux:heading size="lg" level="2">Kode status</flux:heading>
        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
            <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                <thead class="bg-zinc-50 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                    <tr>
                        <th class="w-20 px-4 py-2.5 text-start font-medium">Kode</th>
                        <th class="px-4 py-2.5 text-start font-medium">Kapan</th>
                        <th class="px-4 py-2.5 text-start font-medium">Pesan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($responses as $response)
                        <tr data-test="status-{{ $response['status'] }}">
                            <td class="px-4 py-2.5">
                                <span class="rounded-md px-2 py-0.5 font-mono text-xs font-semibold {{ $response['status'] < 300 ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' }}">{{ $response['status'] }}</span>
                            </td>
                            <td class="px-4 py-2.5 text-zinc-700 dark:text-zinc-300">{{ $response['scenario'] }}</td>
                            <td class="px-4 py-2.5 font-mono text-[13px] text-zinc-600 dark:text-zinc-400">{{ $response['body']['message'] ?? 'Notula (lihat contoh respons)' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <flux:callout icon="shield-check" heading="Simpan token di server">
        <flux:callout.text>
            Token memberi akses baca ke notula. Simpan di sisi server sistem pemanggil, jangan di kode peramban atau aplikasi ponsel.
            Setiap pemanggilan tercatat di log aktivitas. Bila token bocor, cabut di halaman Token API lalu buat token baru.
        </flux:callout.text>
    </flux:callout>
</section>
