@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')
@use('App\Enums\MinuteSection')

<section class="w-full space-y-6"
    x-data="{
        tab: 'jalannya',
        active: null,
        segmentStarts: @js($segmentStarts),
        sorot(key, seqs) {
            if (this.active === key) {
                this.unselect();
                return;
            }
            this.active = key;
            this.$dispatch('sorot-segmen', { seqs: seqs });
            if (seqs && seqs.length > 0 && this.segmentStarts[seqs[0]] !== undefined) {
                this.$dispatch('seek-audio', { time: this.segmentStarts[seqs[0]] / 1000 });
            }
        },
        unselect() {
            this.active = null;
            this.$dispatch('sorot-segmen', { seqs: [] });
        },
        showItem(id) {
            this.tab = 'rincian';
            this.$nextTick(() => document.getElementById('butir-' + id)?.scrollIntoView({ block: 'center', behavior: (window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth') }));
        },
    }"
    x-on:keydown.escape.window="unselect()">
    {{-- Gaya sorotan kartu notula & tombol kontrol di mode terang maupun gelap --}}
    <style>
    /* Kartu paragraf & butir di kolom kiri */
    .notula-card {
        transition: background-color 0.15s ease, box-shadow 0.15s ease;
    }
    .notula-card:hover:not(.notula-card-active) {
        background-color: color-mix(in srgb, var(--color-zinc-500) 5%, transparent);
    }

    /* Kartu aktif mengikuti warna aksen SINORA (maroon SIGAP). */
    .notula-card-active {
        background-color: color-mix(in srgb, var(--color-accent) 7%, transparent) !important;
        box-shadow: inset 0 0 0 2px var(--color-accent) !important;
    }
    .dark .notula-card-active {
        background-color: color-mix(in srgb, var(--color-accent) 14%, transparent) !important;
    }

    /* Tombol pengatur kecepatan audio */
    .rate-btn {
        transition: background-color 0.15s ease;
    }
    .rate-btn:hover {
        background-color: color-mix(in srgb, var(--color-zinc-500) 10%, transparent);
    }

    /* Kontainer scroll mandiri kolom notula */
    .editor-scroll-panel {
        /* Acuan posisi untuk teks sr-only di dalamnya; tanpa ini teks itu memanjangkan halaman. */
        position: relative;
        max-height: calc(100vh - 140px) !important;
        min-height: 420px !important;
        overflow-y: auto !important;
        overscroll-behavior: contain;
    }
    .editor-scroll-panel::-webkit-scrollbar {
        width: 6px;
    }
    .editor-scroll-panel::-webkit-scrollbar-track {
        background: transparent;
    }
    .editor-scroll-panel::-webkit-scrollbar-thumb {
        background-color: rgba(156, 163, 175, 0.4);
        border-radius: 9999px;
    }
    .dark .editor-scroll-panel::-webkit-scrollbar-thumb {
        background-color: rgba(113, 113, 122, 0.5);
    }
    </style>
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1">
            <flux:heading size="xl" level="1">{{ $meeting->title }}</flux:heading>
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-500 dark:text-zinc-400">
                <span>{{ MeetingTimeFormatter::hariTanggal($meeting->date) }}</span>
                @if ($minute)
                    @if ($minute->isEditable())
                        <span>Versi kerja {{ $minute->version }}</span>
                        @if ($minute->edited_at)
                            <span data-autosave class="inline-flex items-center gap-1 rounded-full bg-accent/10 px-2 py-0.5 text-xs font-medium text-accent-content"><flux:icon.check-circle variant="micro" /> Tersimpan otomatis {{ MeetingTimeFormatter::jam($minute->edited_at) }}</span>
                        @else
                            {{-- Notula yang diimpor sebelum ada versi tersimpan belum punya versi pembanding. --}}
                            <span>Belum ada perubahan{{ $savedVersions->isNotEmpty() ? ' sejak versi '.$savedVersions->first()->version : '' }}</span>
                        @endif
                    @else
                        <span>Notula versi {{ $minute->version }} ({{ $minute->status->label() }})</span>
                    @endif
                @endif
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($minute)
                <flux:button icon="users" :href="route('meetings.speakers', $meeting)" wire:navigate>Pembicara</flux:button>
            @endif
            <flux:button icon="arrow-left" :href="route('meetings.show', $meeting)" wire:navigate>Kembali ke rapat</flux:button>
        </div>
    </div>

    @if ($minute === null)
        <flux:callout icon="information-circle" heading="Draf notula belum tersedia">
            <flux:callout.text>Draf dibuat setelah rekaman rapat selesai diproses.</flux:callout.text>
        </flux:callout>
    @else
        @if ($revision)
            <flux:callout variant="warning" icon="document-duplicate" :heading="'Revisi dari notula final '.$revision['document_no']">
                <flux:callout.text>{{ $revision['note'] }}</flux:callout.text>
                <flux:callout.text class="mt-1 text-xs">Dibuat oleh {{ $revision['by'] }}, {{ MeetingTimeFormatter::stempel($revision['at']) }}. Setelah disunting, ajukan untuk ditandatangani ulang; versi revisi terbit dengan nomor dokumen baru.</flux:callout.text>
            </flux:callout>
        @endif

        @if ($revisionRequest)
            <flux:callout variant="warning" icon="arrow-uturn-left" :heading="'Revisi diminta oleh '.$revisionRequest['by']">
                <flux:callout.text>{{ $revisionRequest['note'] }}</flux:callout.text>
                <flux:callout.text class="mt-1 text-xs">{{ MeetingTimeFormatter::stempel($revisionRequest['at']) }}</flux:callout.text>
            </flux:callout>
        @endif

        @if ($awaitingSignature)
            <flux:callout icon="pencil" heading="Notula menunggu tanda tangan">
                <flux:callout.text>Versi {{ $minute->version }} sudah diajukan dan tidak dapat disunting kecuali pengajuan ditarik atau revisi diminta.</flux:callout.text>
                <div class="mt-3">
                    <flux:button size="sm" variant="primary" :href="route('meetings.sign', $meeting)" wire:navigate>Buka halaman tanda tangan</flux:button>
                </div>
            </flux:callout>
        @endif

        @if ($minute?->isFinal())
            <flux:callout icon="check-badge" heading="Notula final">
                <flux:callout.text>Versi {{ $minute->version }} sudah terbit dan tidak dapat diubah. Perbaikan dilakukan lewat versi revisi yang ditandatangani ulang dan terbit dengan nomor dokumen baru.</flux:callout.text>
                @can('revise', $meeting)
                    <div class="mt-3">
                        <flux:button size="sm" :href="route('meetings.show', $meeting)" wire:navigate>Buat versi revisi di halaman rapat</flux:button>
                    </div>
                @endcan
            </flux:callout>
        @endif

        {{-- Versi (KF-12): Simpan versi membekukan versi kerja; versi 1 berisi draf asli dari AI. --}}
        <div class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-lg border border-zinc-200 px-4 py-3 dark:border-zinc-700">
            @if ($canEdit)
                <form wire:submit="saveVersion" novalidate class="flex w-full min-w-0 items-center gap-2 sm:w-auto sm:flex-1">
                    <div class="min-w-0 flex-1">
                        <flux:input wire:model="versionNote" size="sm" label="Catatan versi" label:sr-only aria-label="Catatan versi" placeholder="Catatan versi (opsional), mis. setelah dicek dengan rekaman…" />
                    </div>
                    <flux:button type="submit" size="sm" icon="bookmark-square">Simpan versi</flux:button>
                </form>
            @endif
            <details class="group text-sm">
                <summary class="cursor-pointer select-none font-medium text-zinc-700 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white">Riwayat versi ({{ $savedVersions->count() }})</summary>
                <ul class="mt-2 space-y-1">
                    @foreach ($savedVersions as $saved)
                        <li wire:key="versi-{{ $saved->id }}">
                            <span class="font-medium">Versi {{ $saved->version }}</span>
                            @if ($saved->revision_note)
                                ({{ $saved->revision_note }})
                            @endif
                            oleh {{ $saved->creator?->name ?? 'Sistem' }}, {{ MeetingTimeFormatter::stempel($saved->saved_at) }}
                            @if ($minute && $saved->id !== $minute->id)
                                <a href="{{ route('meetings.versions', ['meeting' => $meeting, 'dari' => $saved->version, 'ke' => $minute->version]) }}" wire:navigate
                                    class="ms-1 font-medium text-accent-content underline-offset-2 hover:underline">Bandingkan{{ $canEdit ? ' atau pulihkan' : '' }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </details>
        </div>

        @if ($unresolved > 0)
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm dark:border-amber-800 dark:bg-amber-950/30" role="status">
                <flux:icon.lock-closed variant="mini" class="size-5 shrink-0 text-amber-600 dark:text-amber-400" />
                <p class="min-w-56 flex-1 text-amber-900 dark:text-amber-100">
                    <span class="font-semibold">{{ $unresolved }} bagian belum dikonfirmasi.</span>
                    Salin Teks, Ajukan Tanda Tangan, dan Ekspor PDF dikunci sampai semua bagian bertanda dikonfirmasi atau dihapus.
                </p>
                @if ($canEdit)
                    <flux:button size="sm" wire:click="confirmAll">Konfirmasi Semua</flux:button>
                @endif
            </div>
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

        @if ($canEdit && $unresolved === 0)
            {{-- Ajukan Tanda Tangan (UC-08, KF-14): dikunci selama ada bagian bertanda (KNF-21). --}}
            <div class="flex flex-wrap items-center gap-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:button icon="pencil-square" wire:click="submitForSignature"
                    wire:confirm="Ajukan versi kerja ini untuk ditandatangani? Setelah diajukan, notula tidak dapat disunting kecuali pengajuan ditarik atau revisi diminta.">Ajukan Tanda Tangan</flux:button>
                <flux:text>Penanda tangan: {{ collect($signerRoles)->map(fn ($role) => $role->label())->implode(' dan ') }}.</flux:text>
            </div>
        @endif

        {{-- Narasi lebih lebar dari panel transkrip (3:2): narasi adalah isi utama yang disunting. --}}
        <div class="grid gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <div class="min-w-0">
                <div class="flex items-center justify-between border-b border-zinc-200 pt-1.5 dark:border-zinc-700">
                    <div class="flex gap-2" role="tablist">
                        <button type="button" role="tab" x-on:click="tab = 'jalannya'" :aria-selected="tab === 'jalannya'"
                            class="-mb-px border-b-2 px-3 py-2 text-sm font-medium"
                            :class="tab === 'jalannya' ? 'border-accent text-zinc-900 dark:text-white font-semibold' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'">Jalannya Rapat</button>
                        <button type="button" role="tab" x-on:click="tab = 'rincian'" :aria-selected="tab === 'rincian'"
                            class="-mb-px border-b-2 px-3 py-2 text-sm font-medium"
                            :class="tab === 'rincian' ? 'border-accent text-zinc-900 dark:text-white font-semibold' : 'border-transparent text-zinc-500 hover:text-zinc-700 dark:text-zinc-400 dark:hover:text-zinc-200'">Rincian</button>
                    </div>
                </div>

                <div x-show="tab === 'jalannya'" class="editor-scroll-panel space-y-3 py-4 pe-2" role="tabpanel" x-on:click.self="unselect()">
                    @if ($canEdit && $newSection === MinuteSection::JalannyaRapat->value && $newAfter === 0)
                        @include('livewire.editor.partials.new-item', ['label' => 'Paragraf baru'])
                    @endif

                    <div class="space-y-3" @if ($canEdit) wire:sort="sortItem" @endif x-on:click.self="unselect()">
                        @forelse ($paragraphs as $paragraph)
                            @php($seqs = array_column($paragraph->evidence ?? [], 'segment_seq'))
                            <article id="paragraf-{{ $paragraph->id }}" wire:key="paragraf-{{ $paragraph->id }}" tabindex="0"
                                @if ($canEdit) wire:sort:item="{{ $paragraph->id }}" @endif
                                class="notula-card cursor-pointer rounded-lg border p-4 {{ $paragraph->isUnresolvedFlag() ? 'border-amber-300 bg-amber-50/50 dark:border-amber-800 dark:bg-amber-950/25' : 'border-zinc-200 dark:border-zinc-700' }}"
                                :class="active === 'paragraf-{{ $paragraph->id }}' ? 'notula-card-active' : ''"
                                x-on:click="sorot('paragraf-{{ $paragraph->id }}', @js($seqs))"
                                x-on:keydown.enter.self="sorot('paragraf-{{ $paragraph->id }}', @js($seqs))" x-on:keydown.space.self.prevent="sorot('paragraf-{{ $paragraph->id }}', @js($seqs))">
                                <div class="flex gap-3">
                                    <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-accent/10 text-sm font-semibold tabular-nums text-accent-content"><span class="sr-only">Paragraf </span>{{ $loop->iteration }}</span>
                                    <div class="min-w-0 flex-1">
                                        @if ($canEdit && $editingId === $paragraph->id)
                                            <x-editor.item-form label="Isi paragraf" />
                                        @else
                                            <p class="max-w-[70ch] break-words text-pretty leading-relaxed">{{ $speakers->replaceIn($paragraph->text) }}</p>
                                        @endif
                                    </div>
                                </div>
                                <div class="mt-2 flex flex-wrap gap-2 ps-10 text-xs">
                                    @if (isset($seqs[0], $segmentStarts[$seqs[0]]))
                                        <span class="rounded bg-zinc-100 px-2 py-0.5 font-mono tabular-nums dark:bg-zinc-700">{{ MeetingTimeFormatter::offset($segmentStarts[$seqs[0]]) }}</span>
                                    @elseif ($paragraph->origin_key === null)
                                        <span class="rounded bg-zinc-100 px-2 py-0.5 dark:bg-zinc-700">Ditulis notulis, tanpa sumber transkrip</span>
                                    @endif
                                    @foreach ($paragraph->item_keys ?? [] as $key)
                                        @isset($itemsByKey[$key])
                                            <button type="button" class="rounded border border-zinc-200 px-2 py-0.5 text-zinc-700 hover:border-accent hover:text-accent-content dark:border-zinc-600 dark:text-zinc-200"
                                                x-on:click.stop="showItem({{ $itemsByKey[$key]->id }})">{{ $itemsByKey[$key]->section->label() }}</button>
                                        @endisset
                                    @endforeach
                                </div>
                                <x-editor.flag-status :item="$paragraph" :can-edit="$canEdit" />
                                @if ($canEdit && $editingId !== $paragraph->id)
                                    <x-editor.item-actions :item="$paragraph" :first="$loop->first" :last="$loop->last" add-label="Tambah paragraf di bawah" />
                                @endif
                            </article>

                            @if ($canEdit && $newSection === MinuteSection::JalannyaRapat->value && $newAfter === $paragraph->position)
                                @include('livewire.editor.partials.new-item', ['label' => 'Paragraf baru'])
                            @endif
                        @empty
                            <flux:text>Draf belum memuat paragraf jalannya rapat.</flux:text>
                        @endforelse
                    </div>

                    @if ($canEdit)
                        @if ($newSection === MinuteSection::JalannyaRapat->value && $newAfter === null)
                            @include('livewire.editor.partials.new-item', ['label' => 'Paragraf baru'])
                        @else
                            <flux:button size="sm" icon="plus" wire:click="startNew('{{ MinuteSection::JalannyaRapat->value }}')">Tambah paragraf</flux:button>
                        @endif
                    @endif
                </div>

                <div x-show="tab === 'rincian'" x-cloak class="editor-scroll-panel space-y-6 py-4 pe-2" role="tabpanel" x-on:click.self="unselect()">
                    @if ($canEdit)
                        <livewire:editor.topic-manager :meeting="$meeting" wire:key="kelola-topik" />
                    @endif
                    @foreach ($sections as $group)
                        @continue(! $canEdit && $group['items']->isEmpty())
                        @php($section = $group['section'])
                        <div class="space-y-3" wire:key="bagian-{{ $section->value }}">
                            <flux:heading size="lg" level="2">{{ $section->label() }}</flux:heading>
                            <div class="space-y-3" @if ($canEdit) wire:sort="sortItem" @endif x-on:click.self="unselect()">
                                @foreach ($group['items'] as $item)
                                    @php($seqs = array_column($item->evidence ?? [], 'segment_seq'))
                                    <article id="butir-{{ $item->id }}" wire:key="butir-{{ $item->id }}" tabindex="0"
                                        @if ($canEdit) wire:sort:item="{{ $item->id }}" @endif
                                        class="notula-card cursor-pointer rounded-lg border p-4 {{ $item->isUnresolvedFlag() ? 'border-amber-300 bg-amber-50/50 dark:border-amber-800 dark:bg-amber-950/25' : 'border-zinc-200 dark:border-zinc-700' }}"
                                        :class="active === 'butir-{{ $item->id }}' ? 'notula-card-active' : ''"
                                        x-on:click="sorot('butir-{{ $item->id }}', @js($seqs))"
                                        x-on:keydown.enter.self="sorot('butir-{{ $item->id }}', @js($seqs))" x-on:keydown.space.self.prevent="sorot('butir-{{ $item->id }}', @js($seqs))">
                                        @if ($canEdit && $editingId === $item->id)
                                            <x-editor.item-form label="Isi butir" :follow-up="$section === MinuteSection::TindakLanjut" />
                                        @else
                                            <p class="max-w-[70ch] break-words text-pretty leading-relaxed">{{ $speakers->replaceIn($item->text) }}</p>
                                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                                @if (isset($seqs[0], $segmentStarts[$seqs[0]]))
                                                    <span class="font-mono">{{ MeetingTimeFormatter::offset($segmentStarts[$seqs[0]]) }}</span>
                                                @elseif ($item->origin_key === null)
                                                    <span>Ditulis notulis, tanpa sumber transkrip</span>
                                                @endif
                                                @if ($item->topic)
                                                    <span>Topik: {{ $item->topic->title }}</span>
                                                @endif
                                                @if ($section === MinuteSection::TindakLanjut || $item->assignee !== null)
                                                    <span>Penanggung jawab: {{ $item->assignee ?? '-' }}</span>
                                                @endif
                                                @if ($section === MinuteSection::TindakLanjut || $item->due_date !== null)
                                                    <span>Tenggat: {{ $item->due_date ? MeetingTimeFormatter::hariTanggal($item->due_date) : '-' }}</span>
                                                @endif
                                            </div>
                                        @endif
                                        <x-editor.flag-status :item="$item" :can-edit="$canEdit" />
                                        @if ($canEdit && $editingId !== $item->id)
                                            <x-editor.item-actions :item="$item" :first="$loop->first" :last="$loop->last" />
                                        @endif
                                    </article>

                                    @if ($canEdit && $newSection === $section->value && $newAfter === $item->position)
                                        @include('livewire.editor.partials.new-item', ['label' => 'Butir baru', 'followUp' => $section === MinuteSection::TindakLanjut])
                                    @endif
                                @endforeach
                            </div>

                            @if ($canEdit)
                                @if ($newSection === $section->value && $newAfter === null)
                                    @include('livewire.editor.partials.new-item', ['label' => 'Butir baru', 'followUp' => $section === MinuteSection::TindakLanjut])
                                @else
                                    <flux:button size="sm" icon="plus" wire:click="startNew('{{ $section->value }}')">Tambah butir {{ $section->label() }}</flux:button>
                                @endif
                            @elseif ($group['items']->isEmpty())
                                <flux:text>Belum ada butir.</flux:text>
                            @endif
                        </div>
                    @endforeach

                    @if (! $canEdit && collect($sections)->every(fn ($group) => $group['items']->isEmpty()))
                        <flux:text>Draf belum memuat butir rincian.</flux:text>
                    @endif
                </div>
            </div>

            <div class="space-y-4">
                @if ($playbackUrl)
                    <div class="rounded-lg border border-zinc-200 bg-white p-4 shadow-sm dark:border-zinc-700 dark:bg-zinc-800"
                        x-data="{
                            rate: 1,
                            seek(seconds) {
                                const player = this.$refs.player;
                                if (player) {
                                    player.currentTime = seconds;
                                    player.play();
                                }
                            },
                            setRate(r) {
                                this.rate = r;
                                if (this.$refs.player) {
                                    this.$refs.player.playbackRate = r;
                                }
                            }
                        }"
                        x-on:seek-audio.window="seek($event.detail.time)">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <flux:icon icon="speaker-wave" class="size-5 text-zinc-500 dark:text-zinc-400" />
                                <div>
                                    <flux:heading size="sm">Rekaman Audio Rapat</flux:heading>
                                    <flux:text class="text-xs">Klik kalimat untuk melompat ke detik pembicara berbicara.</flux:text>
                                </div>
                            </div>
                            <div class="flex items-center gap-1 text-xs text-zinc-500 dark:text-zinc-400">
                                <span>Kecepatan:</span>
                                <button type="button" @click="setRate(1)" :aria-pressed="rate === 1 ? 'true' : 'false'" :class="rate === 1 ? 'bg-accent/10 font-semibold text-accent-content' : 'text-zinc-600 dark:text-zinc-300'" class="rate-btn min-h-7 rounded px-2 py-1 tabular-nums">1×</button>
                                <button type="button" @click="setRate(1.25)" :aria-pressed="rate === 1.25 ? 'true' : 'false'" :class="rate === 1.25 ? 'bg-accent/10 font-semibold text-accent-content' : 'text-zinc-600 dark:text-zinc-300'" class="rate-btn min-h-7 rounded px-2 py-1 tabular-nums">1,25×</button>
                                <button type="button" @click="setRate(1.5)" :aria-pressed="rate === 1.5 ? 'true' : 'false'" :class="rate === 1.5 ? 'bg-accent/10 font-semibold text-accent-content' : 'text-zinc-600 dark:text-zinc-300'" class="rate-btn min-h-7 rounded px-2 py-1 tabular-nums">1,5×</button>
                            </div>
                        </div>
                        <audio x-ref="player"
                            id="meeting-audio-player"
                            src="{{ $playbackUrl }}"
                            controls
                            preload="metadata"
                            class="mt-3 w-full"
                            x-on:timeupdate="$dispatch('audio-waktu', { ms: $el.currentTime * 1000 })">
                        </audio>
                    </div>
                @else
                    {{-- Pemutar menunggu rekaman yang siap diputar atau pekerjaan AI yang berhasil. --}}
                    <div class="rounded-lg border border-dashed border-zinc-300 p-4 text-sm text-zinc-500 dark:border-zinc-600 dark:text-zinc-400">
                        Pemutar audio belum tersedia untuk rapat ini.
                    </div>
                @endif

                <livewire:editor.transcript-panel :meeting="$meeting" />
            </div>
        </div>
    @endif
</section>
