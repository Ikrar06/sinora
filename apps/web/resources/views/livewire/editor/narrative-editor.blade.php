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
        // Lompat ke bagian bertanda berikutnya yang belum dikonfirmasi (paragraf lalu butir rincian).
        berikutnya() {
            const semua = [...document.querySelectorAll('[data-perlu-tinjau]')];
            if (semua.length === 0) { return; }
            const posisi = semua.findIndex((el) => el.id === this.active);
            const tujuan = semua[(posisi + 1) % semua.length];
            this.tab = tujuan.id.startsWith('butir-') ? 'rincian' : 'jalannya';
            this.$nextTick(() => {
                tujuan.scrollIntoView({ block: 'center', behavior: (window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth') });
                tujuan.focus({ preventScroll: true });
                if (this.active !== tujuan.id) { this.sorot(tujuan.id, JSON.parse(tujuan.dataset.seqs || '[]')); }
            });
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

        {{-- Bilah alat editor: kemajuan tinjauan bagian bertanda (KF-11, KNF-21), Salin Teks (KF-24), Ajukan Tanda
             Tangan (UC-08, KF-14), dan Versi (KF-12). Menempel di atas saat halaman digulir. --}}
        @php($reviewed = $flaggedTotal - $unresolved)
        <div class="sticky top-0 z-20 -mx-1 rounded-xl border border-zinc-200 bg-white/95 px-4 py-3 shadow-sm backdrop-blur supports-[backdrop-filter]:bg-white/80 dark:border-zinc-700 dark:bg-zinc-900/95 dark:supports-[backdrop-filter]:bg-zinc-900/80"
            x-data="{ panel: null, buka(nama) { this.panel = this.panel === nama ? null : nama } }" data-test="bilah-editor">
            <div class="flex flex-wrap items-center gap-x-5 gap-y-3">
                <div class="min-w-56 flex-1" role="status">
                    @if ($unresolved > 0)
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                            <span class="font-semibold text-amber-800 dark:text-amber-200">{{ $unresolved }} bagian belum dikonfirmasi</span>
                            <span class="text-zinc-500 dark:text-zinc-400">{{ $reviewed }} dari {{ $flaggedTotal }} bagian bertanda sudah ditinjau</span>
                        </div>
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-amber-100 dark:bg-amber-950/60" aria-hidden="true">
                            <div class="h-full rounded-full bg-amber-500 transition-[width] duration-300" style="width: {{ $flaggedTotal > 0 ? round($reviewed / $flaggedTotal * 100) : 0 }}%"></div>
                        </div>
                    @elseif ($flaggedTotal > 0)
                        <p class="flex items-center gap-1.5 text-sm font-medium text-emerald-700 dark:text-emerald-400"><flux:icon.check-circle variant="mini" class="size-4" /> Semua {{ $flaggedTotal }} bagian bertanda sudah ditinjau</p>
                    @else
                        <p class="text-sm text-zinc-600 dark:text-zinc-300">Tidak ada bagian bertanda. Periksa isi notula, lalu salin atau ajukan.</p>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if ($unresolved > 0)
                        <flux:button size="sm" icon="arrow-down" x-on:click="berikutnya()">Berikutnya</flux:button>
                        @if ($canEdit)
                            <flux:button size="sm" wire:click="confirmAll" wire:confirm="Konfirmasi semua {{ $unresolved }} bagian bertanda? Lakukan ini hanya bila isinya sudah Anda periksa terhadap rekaman.">Konfirmasi Semua</flux:button>
                        @endif
                    @endif
                    <flux:button size="sm" variant="ghost" icon="clock" x-on:click="buka('versi')" ::aria-expanded="panel === 'versi'">Versi</flux:button>
                    @if ($sigapText !== null && $unresolved === 0)
                        <flux:button size="sm" icon="eye" variant="ghost" x-on:click="buka('pratinjau')" ::aria-expanded="panel === 'pratinjau'">Pratinjau</flux:button>
                    @endif
                    @if ($canEdit && $unresolved === 0)
                        <flux:button size="sm" icon="pencil-square" wire:click="submitForSignature"
                            wire:confirm="Ajukan versi kerja ini untuk ditandatangani? Setelah diajukan, notula tidak dapat disunting kecuali pengajuan ditarik atau revisi diminta. Penanda tangan: {{ collect($signerRoles)->map(fn ($role) => $role->label())->implode(' dan ') }}.">Ajukan Tanda Tangan</flux:button>
                    @elseif ($canEdit)
                        <flux:tooltip content="Dikunci sampai semua bagian bertanda dikonfirmasi atau dihapus">
                            <div><flux:button size="sm" icon="lock-closed" disabled>Ajukan Tanda Tangan</flux:button></div>
                        </flux:tooltip>
                    @endif
                    @if ($sigapText !== null && $unresolved === 0)
                        {{-- Salin Teks: teks ada di halaman hanya bila tidak terkunci. Clipboard API butuh HTTPS atau
                             localhost, jadi ada cadangan seleksi textarea. --}}
                        <div x-data="{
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
                                    if (copied) {
                                        this.$wire.recordCopy();
                                        $flux.toast({ variant: 'success', text: 'Teks disalin. Tempel ke kolom Jalannya Rapat di SIGAP.' });
                                    } else {
                                        $flux.toast({ variant: 'warning', text: 'Teks tidak dapat disalin otomatis. Salin dari Pratinjau.' });
                                        panel = 'pratinjau';
                                    }
                                },
                            }">
                            <flux:button size="sm" variant="primary" icon="clipboard-document" x-on:click="copy()">Salin Teks</flux:button>
                            <textarea x-ref="sigapText" class="sr-only" readonly tabindex="-1" aria-hidden="true">{{ $sigapText }}</textarea>
                        </div>
                    @elseif ($unresolved > 0)
                        <flux:tooltip content="Dikunci sampai semua bagian bertanda dikonfirmasi atau dihapus">
                            <div><flux:button size="sm" icon="lock-closed" disabled>Salin Teks</flux:button></div>
                        </flux:tooltip>
                    @endif
                </div>
            </div>

            {{-- Panel Versi: simpan versi dan riwayat. --}}
            <div x-show="panel === 'versi'" x-cloak class="mt-3 space-y-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                @if ($canEdit)
                    <form wire:submit="saveVersion" novalidate class="flex flex-wrap items-center gap-2">
                        <div class="min-w-48 flex-1">
                            <flux:input wire:model="versionNote" size="sm" label="Catatan versi" label:sr-only aria-label="Catatan versi" placeholder="Catatan versi (opsional), mis. setelah dicek dengan rekaman…" />
                        </div>
                        <flux:button type="submit" size="sm" icon="bookmark-square">Simpan versi</flux:button>
                    </form>
                @endif
                <div class="text-sm">
                    <div class="font-medium text-zinc-700 dark:text-zinc-300">Riwayat versi ({{ $savedVersions->count() }})</div>
                    <ul class="mt-2 space-y-1 text-zinc-600 dark:text-zinc-400">
                        @forelse ($savedVersions as $saved)
                            <li wire:key="versi-{{ $saved->id }}">
                                <span class="font-medium text-zinc-800 dark:text-zinc-200">Versi {{ $saved->version }}</span>
                                @if ($saved->revision_note)
                                    ({{ $saved->revision_note }})
                                @endif
                                oleh {{ $saved->creator?->name ?? 'Sistem' }}, {{ MeetingTimeFormatter::stempel($saved->saved_at) }}
                                @if ($minute && $saved->id !== $minute->id)
                                    <a href="{{ route('meetings.versions', ['meeting' => $meeting, 'dari' => $saved->version, 'ke' => $minute->version]) }}" wire:navigate
                                        class="ms-1 font-medium text-accent-content underline-offset-2 hover:underline">Bandingkan{{ $canEdit ? ' atau pulihkan' : '' }}</a>
                                @endif
                            </li>
                        @empty
                            <li>Belum ada versi tersimpan.</li>
                        @endforelse
                    </ul>
                </div>
            </div>

            @if ($sigapText !== null && $unresolved === 0)
                <div x-show="panel === 'pratinjau'" x-cloak class="mt-3 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                    <flux:text class="text-sm">Teks bernomor siap ditempel ke kolom Catatan Notulensi / Jalannya Rapat di SIGAP.</flux:text>
                    <pre class="mt-2 max-h-72 overflow-y-auto whitespace-pre-wrap break-words rounded-lg bg-zinc-50 p-3 font-sans text-sm dark:bg-zinc-800">{{ $sigapText }}</pre>
                </div>
            @endif
        </div>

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
                            <article id="paragraf-{{ $paragraph->id }}" wire:key="paragraf-{{ $paragraph->id }}" tabindex="0" data-seqs="{{ json_encode($seqs) }}"
                                @if ($paragraph->isUnresolvedFlag()) data-perlu-tinjau @endif
                                @if ($canEdit && $editingId !== $paragraph->id) x-on:dblclick="$wire.edit({{ $paragraph->id }})" title="Klik dua kali untuk menyunting" @endif
                                @if ($canEdit) wire:sort:item="{{ $paragraph->id }}" @endif
                                class="notula-card group cursor-pointer rounded-lg border p-4 {{ $paragraph->isUnresolvedFlag() ? 'border-amber-300 bg-amber-50/50 dark:border-amber-800 dark:bg-amber-950/25' : 'border-zinc-200 dark:border-zinc-700' }}"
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
                                <div class="mt-2 flex min-h-7 flex-wrap items-center gap-2 ps-10 text-xs">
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
                                    @if ($canEdit && $editingId !== $paragraph->id)
                                        <x-editor.item-actions :item="$paragraph" :first="$loop->first" :last="$loop->last" add-label="Tambah paragraf di bawah" />
                                    @endif
                                </div>
                                <x-editor.flag-status :item="$paragraph" :can-edit="$canEdit" />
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
                                    <article id="butir-{{ $item->id }}" wire:key="butir-{{ $item->id }}" tabindex="0" data-seqs="{{ json_encode($seqs) }}"
                                @if ($item->isUnresolvedFlag()) data-perlu-tinjau @endif
                                @if ($canEdit && $editingId !== $item->id) x-on:dblclick="$wire.edit({{ $item->id }})" title="Klik dua kali untuk menyunting" @endif
                                        @if ($canEdit) wire:sort:item="{{ $item->id }}" @endif
                                        class="notula-card group cursor-pointer rounded-lg border p-4 {{ $item->isUnresolvedFlag() ? 'border-amber-300 bg-amber-50/50 dark:border-amber-800 dark:bg-amber-950/25' : 'border-zinc-200 dark:border-zinc-700' }}"
                                        :class="active === 'butir-{{ $item->id }}' ? 'notula-card-active' : ''"
                                        x-on:click="sorot('butir-{{ $item->id }}', @js($seqs))"
                                        x-on:keydown.enter.self="sorot('butir-{{ $item->id }}', @js($seqs))" x-on:keydown.space.self.prevent="sorot('butir-{{ $item->id }}', @js($seqs))">
                                        @if ($canEdit && $editingId === $item->id)
                                            <x-editor.item-form label="Isi butir" :follow-up="$section === MinuteSection::TindakLanjut" />
                                        @else
                                            <p class="max-w-[70ch] break-words text-pretty leading-relaxed">{{ $speakers->replaceIn($item->text) }}</p>
                                            <div class="mt-2 flex min-h-7 flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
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
                                                @if ($canEdit)
                                                    <x-editor.item-actions :item="$item" :first="$loop->first" :last="$loop->last" />
                                                @endif
                                            </div>
                                        @endif
                                        <x-editor.flag-status :item="$item" :can-edit="$canEdit" />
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
