@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')
@use('App\Enums\MinuteSection')

<section class="w-full space-y-6"
    x-data="{
        tab: 'jalannya',
        active: null,
        sorot(key, seqs) {
            this.active = key;
            this.$dispatch('sorot-segmen', { seqs: seqs });
        },
        showItem(id) {
            this.tab = 'rincian';
            this.$nextTick(() => document.getElementById('butir-' + id)?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
        },
    }">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1">
            <flux:heading size="xl" level="1">{{ $meeting->title }}</flux:heading>
            <flux:text>
                {{ MeetingTimeFormatter::hariTanggal($meeting->date) }}
                @if ($minute)
                    · Notula versi {{ $minute->version }} ({{ $minute->status->label() }})
                @endif
            </flux:text>
        </div>
        <flux:button icon="arrow-left" :href="route('meetings.show', $meeting)" wire:navigate>Kembali ke rapat</flux:button>
    </div>

    @if ($minute === null)
        <flux:callout icon="information-circle" heading="Draf notula belum tersedia">
            <flux:callout.text>Draf dibuat setelah rekaman rapat selesai diproses.</flux:callout.text>
        </flux:callout>
    @else
        @if ($unresolved > 0)
            <flux:callout variant="warning" icon="lock-closed" :heading="$unresolved.' bagian belum dikonfirmasi'">
                <flux:callout.text>Salin Teks, Ajukan Tanda Tangan, dan Ekspor PDF dikunci sampai semua bagian bertanda dikonfirmasi.</flux:callout.text>
            </flux:callout>
        @elseif ($sigapText !== null)
            {{-- Salin Teks (KF-24): teks ada di halaman hanya bila tidak terkunci. Clipboard API butuh HTTPS atau
                 localhost, jadi ada cadangan seleksi textarea. --}}
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"
                x-data="{
                    status: null,
                    async copy() {
                        const area = this.$refs.sigapText;
                        let copied = false;
                        if (navigator.clipboard && window.isSecureContext) {
                            try { await navigator.clipboard.writeText(area.value); copied = true; } catch (e) {}
                        }
                        if (! copied) {
                            area.select();
                            try { copied = document.execCommand('copy'); } catch (e) {}
                            window.getSelection()?.removeAllRanges();
                        }
                        this.status = copied ? 'ok' : 'gagal';
                        if (copied) { this.$wire.recordCopy(); }
                    },
                }">
                <div class="flex flex-wrap items-center gap-3">
                    <flux:button variant="primary" icon="clipboard-document" x-on:click="copy()">Salin Teks</flux:button>
                    <flux:text>Teks bernomor siap ditempel ke kolom Catatan Notulensi / Jalannya Rapat di SIGAP.</flux:text>
                    <span x-show="status === 'ok'" x-cloak class="text-sm font-medium text-green-700 dark:text-green-400">Teks disalin</span>
                    <span x-show="status === 'gagal'" x-cloak class="text-sm font-medium text-red-700 dark:text-red-400">Teks tidak dapat disalin otomatis. Salin dari pratinjau di bawah.</span>
                </div>
                <details class="mt-3">
                    <summary class="cursor-pointer text-sm">Pratinjau teks</summary>
                    <pre class="mt-2 whitespace-pre-wrap break-words rounded bg-zinc-50 p-3 font-sans text-sm dark:bg-zinc-800">{{ $sigapText }}</pre>
                </details>
                <textarea x-ref="sigapText" class="sr-only" readonly tabindex="-1" aria-hidden="true">{{ $sigapText }}</textarea>
            </div>
        @endif

        <div class="grid gap-6 lg:grid-cols-2">
            <div class="space-y-4">
                <div class="flex gap-2 border-b border-zinc-200 dark:border-zinc-700" role="tablist">
                    <button type="button" role="tab" x-on:click="tab = 'jalannya'" :aria-selected="tab === 'jalannya'"
                        class="-mb-px border-b-2 px-3 py-2 text-sm font-medium"
                        :class="tab === 'jalannya' ? 'border-zinc-800 dark:border-white' : 'border-transparent text-zinc-500 dark:text-zinc-400'">Jalannya Rapat</button>
                    <button type="button" role="tab" x-on:click="tab = 'rincian'" :aria-selected="tab === 'rincian'"
                        class="-mb-px border-b-2 px-3 py-2 text-sm font-medium"
                        :class="tab === 'rincian' ? 'border-zinc-800 dark:border-white' : 'border-transparent text-zinc-500 dark:text-zinc-400'">Rincian</button>
                </div>

                <div x-show="tab === 'jalannya'" class="space-y-3" role="tabpanel">
                    @forelse ($paragraphs as $paragraph)
                        @php($seqs = array_column($paragraph->evidence ?? [], 'segment_seq'))
                        <article id="paragraf-{{ $paragraph->id }}" wire:key="paragraf-{{ $paragraph->id }}" tabindex="0"
                            class="cursor-pointer rounded-lg border p-4 {{ $paragraph->isUnresolvedFlag() ? 'border-amber-300 dark:border-amber-700' : 'border-zinc-200 dark:border-zinc-700' }}"
                            :class="active === 'paragraf-{{ $paragraph->id }}' ? 'ring-2 ring-sky-400' : ''"
                            x-on:click="sorot('paragraf-{{ $paragraph->id }}', @js($seqs))"
                            x-on:keydown.enter="sorot('paragraf-{{ $paragraph->id }}', @js($seqs))">
                            <div class="flex gap-3">
                                <span class="font-semibold">{{ $loop->iteration }}.</span>
                                <p class="flex-1">{{ $speakers->replaceIn($paragraph->text) }}</p>
                            </div>
                            <div class="mt-2 flex flex-wrap gap-2 ps-6 text-xs">
                                @if (isset($seqs[0], $segmentStarts[$seqs[0]]))
                                    <span class="rounded bg-zinc-100 px-2 py-0.5 font-mono dark:bg-zinc-700">{{ MeetingTimeFormatter::offset($segmentStarts[$seqs[0]]) }}</span>
                                @endif
                                @foreach ($paragraph->item_keys ?? [] as $key)
                                    @isset($itemsByKey[$key])
                                        <button type="button" class="rounded bg-sky-50 px-2 py-0.5 text-sky-800 hover:underline dark:bg-sky-900/40 dark:text-sky-200"
                                            x-on:click.stop="showItem({{ $itemsByKey[$key]->id }})">{{ $itemsByKey[$key]->section->label() }}</button>
                                    @endisset
                                @endforeach
                            </div>
                            <x-editor.flag-status :item="$paragraph" :can-edit="$canEdit" />
                        </article>
                    @empty
                        <flux:text>Draf belum memuat paragraf jalannya rapat.</flux:text>
                    @endforelse
                </div>

                <div x-show="tab === 'rincian'" x-cloak class="space-y-6" role="tabpanel">
                    @forelse ($sections as $group)
                        <div class="space-y-3">
                            <flux:heading size="lg" level="2">{{ $group['section']->label() }}</flux:heading>
                            @foreach ($group['items'] as $item)
                                @php($seqs = array_column($item->evidence ?? [], 'segment_seq'))
                                <article id="butir-{{ $item->id }}" wire:key="butir-{{ $item->id }}" tabindex="0"
                                    class="cursor-pointer rounded-lg border p-4 {{ $item->isUnresolvedFlag() ? 'border-amber-300 dark:border-amber-700' : 'border-zinc-200 dark:border-zinc-700' }}"
                                    :class="active === 'butir-{{ $item->id }}' ? 'ring-2 ring-sky-400' : ''"
                                    x-on:click="sorot('butir-{{ $item->id }}', @js($seqs))"
                                    x-on:keydown.enter="sorot('butir-{{ $item->id }}', @js($seqs))">
                                    <p>{{ $speakers->replaceIn($item->text) }}</p>
                                    <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        @if (isset($seqs[0], $segmentStarts[$seqs[0]]))
                                            <span class="font-mono">{{ MeetingTimeFormatter::offset($segmentStarts[$seqs[0]]) }}</span>
                                        @endif
                                        @if ($item->topic)
                                            <span>Topik: {{ $item->topic->title }}</span>
                                        @endif
                                        @if ($group['section'] === MinuteSection::TindakLanjut || $item->assignee !== null)
                                            <span>Penanggung jawab: {{ $item->assignee ?? '-' }}</span>
                                        @endif
                                        @if ($group['section'] === MinuteSection::TindakLanjut || $item->due_date !== null)
                                            <span>Tenggat: {{ $item->due_date ? MeetingTimeFormatter::hariTanggal($item->due_date) : '-' }}</span>
                                        @endif
                                    </div>
                                    <x-editor.flag-status :item="$item" :can-edit="$canEdit" />
                                </article>
                            @endforeach
                        </div>
                    @empty
                        <flux:text>Draf belum memuat butir rincian.</flux:text>
                    @endforelse
                </div>
            </div>

            <livewire:editor.transcript-panel :meeting="$meeting" />
        </div>

        {{-- Pemutar menunggu token playback dari klien AI (B, #41). --}}
        <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-sm text-zinc-500 dark:border-zinc-600 dark:text-zinc-400">
            Pemutar audio belum tersedia untuk rapat ini.
        </div>
    @endif
</section>
