@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1">
            <flux:heading size="xl" level="1">Pemetaan Pembicara</flux:heading>
            <flux:text>{{ $meeting->title }}, {{ MeetingTimeFormatter::hariTanggal($meeting->date) }}</flux:text>
        </div>
        <flux:button icon="arrow-left" :href="route('meetings.editor', $meeting)" wire:navigate>Kembali ke editor</flux:button>
    </div>

    <flux:text class="max-w-[70ch] text-pretty">
        Dengarkan cuplikan setiap label, lalu isi nama dan jabatan pembicaranya. Nama tampil di transkrip;
        di jalannya rapat dan Salin Teks, pembicara disebut dengan jabatannya bila diisi, selain itu dengan namanya.
        Teks transkrip tidak diubah.
    </flux:text>

    @unless ($canEdit)
        <flux:callout icon="lock-closed" heading="Pemetaan hanya dapat dibaca">
            <flux:callout.text>Pemetaan pembicara hanya dapat diubah oleh notulis rapat selama notula masih berupa draf.</flux:callout.text>
        </flux:callout>
    @endunless

    @if ($playbackUrl === null && $speakers->isNotEmpty())
        <flux:text class="text-sm">Cuplikan audio belum tersedia untuk rapat ini.</flux:text>
    @endif

    @php($maxTalk = (int) $speakers->whereNull('merged_into_id')->max('talk_time_ms'))
    <div class="grid items-start gap-4 xl:grid-cols-2">
        @forelse ($speakers as $speaker)
            <article wire:key="pembicara-{{ $speaker->id }}" data-test="pembicara-{{ $speaker->label }}"
                class="rounded-lg border p-4 {{ $speaker->merged_into_id ? 'border-dashed border-zinc-300 dark:border-zinc-600' : 'border-zinc-200 dark:border-zinc-700' }}">
                <div class="flex items-start gap-3">
                    {{-- Inisial nama bila sudah dipetakan; nomor pembicara bila belum. --}}
                    @php($inisial = $speaker->name
                        ? \Illuminate\Support\Str::of($speaker->name)->explode(' ')->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('')
                        : (preg_match('/(\d+)$/', $speaker->label, $cocok) ? $cocok[1] : '?'))
                    <span aria-hidden="true" class="flex size-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold tabular-nums {{ $speaker->name ? 'bg-accent text-accent-foreground' : 'bg-zinc-100 text-zinc-600 ring-1 ring-inset ring-zinc-200 dark:bg-zinc-800 dark:text-zinc-300 dark:ring-zinc-600' }}">{{ $inisial }}</span>
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:heading size="lg" level="2">{{ $names->fullNameFor($speaker->label) }}</flux:heading>
                            <span class="rounded bg-zinc-100 px-2 py-0.5 font-mono text-xs dark:bg-zinc-700">{{ $speaker->label }}</span>
                        </div>
                        <flux:text class="text-sm">
                            @if ($speaker->merged_into_id)
                                Digabungkan ke {{ $speakers->firstWhere('id', $speaker->merged_into_id)?->label }}.
                            @else
                                Waktu bicara {{ MeetingTimeFormatter::offset($speaker->talk_time_ms) }}, {{ $speaker->segments_count }} segmen.
                                @if ($speaker->name)
                                    Disebut di narasi sebagai “{{ $names->nameFor($speaker->label) }}”.
                                @endif
                            @endif
                        </flux:text>
                        @if (! $speaker->merged_into_id && $maxTalk > 0)
                            {{-- Porsi waktu bicara dibanding pembicara terlama, membantu menebak siapa pemimpin rapat. --}}
                            <div class="h-1.5 w-full max-w-64 overflow-hidden rounded-full bg-zinc-100 dark:bg-zinc-700" aria-hidden="true">
                                <div class="h-full rounded-full bg-accent/70" style="width: {{ max(2, (int) round($speaker->talk_time_ms / $maxTalk * 100)) }}%"></div>
                            </div>
                        @endif
                    </div>
                </div>

                @if ($playbackUrl !== null && $speaker->sample_start_ms !== null && $speaker->sample_end_ms !== null)
                    {{-- Fragmen media #t=awal,akhir memutar cuplikan saja (dalam detik). Baris sendiri agar semua kartu seragam. --}}
                    <audio controls preload="none" class="mt-3 h-9 w-full"
                        aria-label="Cuplikan suara {{ $speaker->label }}"
                        src="{{ $playbackUrl }}#t={{ $speaker->sample_start_ms / 1000 }},{{ $speaker->sample_end_ms / 1000 }}"></audio>
                @endif

                @if ($speaker->merged_into_id)
                    @if ($canEdit)
                        <div class="mt-3">
                            <flux:button size="sm" wire:click="unmerge({{ $speaker->id }})">Batalkan penggabungan</flux:button>
                        </div>
                    @endif
                @else
                    @if ($speaker->suggested_name && $speaker->suggested_name !== $speaker->name)
                        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                            <span>Saran dari AI: <strong>{{ $speaker->suggested_name }}</strong></span>
                            @if ($canEdit)
                                <flux:button size="xs" wire:click="useSuggestion({{ $speaker->id }})">Pakai saran</flux:button>
                            @endif
                        </div>
                    @endif

                    @if ($canEdit && $editingId === $speaker->id)
                        <form wire:submit="save" novalidate class="mt-4 space-y-4">
                            <flux:select wire:model.live="userId" label="Pengguna terdaftar"
                                description="Opsional. Memilih pengguna mengisi nama dan jabatannya.">
                                <flux:select.option value="">Bukan pengguna SINORA</flux:select.option>
                                @foreach ($users as $option)
                                    <flux:select.option value="{{ $option->id }}">{{ $option->name }}{{ $option->jabatan ? ' ('.$option->jabatan.')' : '' }}</flux:select.option>
                                @endforeach
                            </flux:select>
                            <div class="grid gap-4 sm:grid-cols-2">
                                <flux:input wire:model="name" label="Nama" badge="Wajib" required />
                                <flux:input wire:model="title" label="Jabatan" description="Contoh: Kepala Bidang Inovasi" />
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <flux:button type="submit" variant="primary" size="sm">Simpan</flux:button>
                                <flux:button size="sm" wire:click="cancel">Batal</flux:button>
                            </div>
                        </form>
                    @elseif ($canEdit)
                        {{-- Gabungkan jarang dipakai: pilihannya muncul setelah tombol Gabungkan… diklik. --}}
                        <div class="mt-3" x-data="{ gabung: false, tujuan: '' }">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:button size="sm" icon="pencil-square" :variant="$speaker->name ? 'outline' : 'primary'" wire:click="edit({{ $speaker->id }})">{{ $speaker->name ? 'Ubah' : 'Petakan' }}</flux:button>
                                @if ($speaker->name)
                                    <flux:button size="sm" variant="ghost" wire:click="clear({{ $speaker->id }})"
                                        wire:confirm="Kosongkan nama dan jabatan {{ $speaker->label }}?">Kosongkan</flux:button>
                                @endif
                                @if ($targets->count() > 1)
                                    <flux:button size="sm" variant="ghost" x-on:click="gabung = ! gabung" ::aria-expanded="gabung">Gabungkan…</flux:button>
                                @endif
                            </div>
                            @if ($targets->count() > 1)
                                <div x-show="gabung" x-cloak class="mt-3 flex min-w-0 max-w-full flex-wrap items-center gap-2 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-800/60">
                                    <span class="text-sm text-zinc-600 dark:text-zinc-300">Suara yang sama dengan</span>
                                    <select x-model="tujuan" aria-label="Gabungkan {{ $speaker->label }} ke"
                                        class="min-w-0 max-w-full rounded-md border border-zinc-200 bg-white px-2 py-1 text-sm dark:border-zinc-600 dark:bg-zinc-800">
                                        <option value="">pilih pembicara…</option>
                                        @foreach ($targets as $target)
                                            @continue($target->id === $speaker->id)
                                            <option value="{{ $target->id }}">{{ $target->label }} ({{ $names->fullNameFor($target->label) }})</option>
                                        @endforeach
                                    </select>
                                    <flux:button size="sm" x-bind:disabled="tujuan === ''"
                                        x-on:click="if (tujuan !== '') window.sinoraKonfirmasi('Gabungkan {{ $speaker->label }} ke pembicara yang dipilih? Semua segmennya akan dipindahkan.').then((ok) => ok && $wire.merge({{ $speaker->id }}, Number(tujuan)))">Gabungkan</flux:button>
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($speaker->segments_count > 0)
                        <div class="mt-3">
                            <button type="button" class="text-sm text-sky-700 hover:underline dark:text-sky-300"
                                wire:click="toggleSegments({{ $speaker->id }})" aria-expanded="{{ $openId === $speaker->id ? 'true' : 'false' }}">
                                {{ $openId === $speaker->id ? 'Sembunyikan segmen' : 'Lihat segmen ('.$speaker->segments_count.')' }}
                            </button>

                            @if ($openId === $speaker->id)
                                <ol class="mt-2 divide-y divide-zinc-100 rounded-md border border-zinc-200 text-sm dark:divide-zinc-800 dark:border-zinc-700">
                                    @foreach ($openSegments as $segment)
                                        <li wire:key="segmen-{{ $segment->id }}" class="flex flex-wrap items-start gap-3 px-3 py-2">
                                            <span class="font-mono text-xs text-zinc-500 dark:text-zinc-400">{{ MeetingTimeFormatter::offset($segment->start_ms) }}</span>
                                            <p class="min-w-48 flex-1">{{ $segment->text_clean }}</p>
                                            @if ($canEdit && $targets->count() > 1)
                                                <select aria-label="Pindahkan segmen {{ $segment->seq }} ke"
                                                    x-on:change="if ($event.target.value !== '') $wire.moveSegment({{ $segment->id }}, Number($event.target.value))"
                                                    class="min-w-0 max-w-full rounded-md border border-zinc-200 bg-white px-2 py-1 text-xs dark:border-zinc-600 dark:bg-zinc-800">
                                                    <option value="">Pindahkan ke…</option>
                                                    @foreach ($targets as $target)
                                                        @continue($target->id === $speaker->id)
                                                        <option value="{{ $target->id }}">{{ $target->label }} ({{ $names->fullNameFor($target->label) }})</option>
                                                    @endforeach
                                                </select>
                                            @endif
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </div>
                    @endif
                @endif
            </article>
        @empty
            <flux:callout icon="information-circle" heading="Belum ada pembicara">
                <flux:callout.text>Label pembicara tersedia setelah rekaman rapat selesai diproses.</flux:callout.text>
            </flux:callout>
        @endforelse
    </div>
</section>
