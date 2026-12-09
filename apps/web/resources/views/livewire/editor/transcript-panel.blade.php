@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

@php($segmentList = $segments->map(fn ($s) => ['seq' => $s->seq, 'start_ms' => $s->start_ms])->values()->all())

{{-- Sorotan bukti dari klik teks & pelacakan audio real-time saat diputar. --}}
<div class="overflow-hidden rounded-lg border border-zinc-200 lg:flex lg:min-h-0 lg:flex-1 lg:flex-col dark:border-zinc-700"
    x-data="{
        marked: [],
        activePlayingSeq: null,
        autoFollow: true,
        segments: @js($segmentList),
        // Gulir hanya kotak transkrip, bukan halaman: kolom kanan menempel, jadi gulir bawaan peramban akan ikut menggeser narasi.
        gulirKe(el, posisi) {
            const kotak = el?.closest('.transcript-scroll-panel');
            if (!kotak) {
                return;
            }
            const atas = el.offsetTop;
            const bawah = atas + el.offsetHeight;
            let tujuan = null;
            if (posisi === 'center') {
                tujuan = atas - (kotak.clientHeight - el.offsetHeight) / 2;
            } else if (atas < kotak.scrollTop) {
                tujuan = atas;
            } else if (bawah > kotak.scrollTop + kotak.clientHeight) {
                tujuan = bawah - kotak.clientHeight;
            }
            if (tujuan !== null) {
                kotak.scrollTo({ top: Math.max(0, tujuan), behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            }
        },
        mark(seqs) {
            this.marked.forEach((el) => el.classList.remove('segmen-evidence'));
            if (!seqs || seqs.length === 0) {
                this.marked = [];
                return;
            }
            this.marked = seqs.map((seq) => document.getElementById('segmen-' + seq)).filter(Boolean);
            this.marked.forEach((el) => el.classList.add('segmen-evidence'));
            this.gulirKe(this.marked[0], 'center');
        },
        selectAndSeek(seq, ms) {
            if (this.activePlayingSeq !== null) {
                document.getElementById('segmen-' + this.activePlayingSeq)?.classList.remove('segmen-playing');
            }
            this.activePlayingSeq = seq;
            const el = document.getElementById('segmen-' + seq);
            if (el) {
                el.classList.add('segmen-playing');
            }
            this.$dispatch('seek-audio', { time: ms / 1000 });
        },
        onAudioTime(ms) {
            if (!this.autoFollow || !this.segments.length) return;
            let current = null;
            for (let i = 0; i < this.segments.length; i++) {
                if (this.segments[i].start_ms <= ms) {
                    current = this.segments[i].seq;
                } else {
                    break;
                }
            }
            if (current !== null && current !== this.activePlayingSeq) {
                if (this.activePlayingSeq !== null) {
                    document.getElementById('segmen-' + this.activePlayingSeq)?.classList.remove('segmen-playing');
                }
                this.activePlayingSeq = current;
                const el = document.getElementById('segmen-' + current);
                if (el) {
                    el.classList.add('segmen-playing');
                    this.gulirKe(el, 'nearest');
                }
            }
        }
    }"
    x-on:sorot-segmen.window="mark($event.detail.seqs)"
    x-on:audio-waktu.window="onAudioTime($event.detail.ms)">
    {{-- Gaya sorotan transkrip dengan kontras tinggi di mode terang maupun gelap --}}
    <style>
    /* Segmen transkrip: tint dari token, tanpa garis samping. */
    .segmen-item { transition: background-color 0.15s ease; }
    .segmen-item:hover:not(.segmen-playing):not(.segmen-evidence) {
        background-color: color-mix(in srgb, var(--color-zinc-500) 6%, transparent);
    }

    /* Bukti dari butir notula yang dipilih di kolom kiri. */
    .segmen-evidence { background-color: var(--color-amber-50) !important; }
    .segmen-evidence .segmen-meta { color: var(--color-amber-800) !important; }
    .dark .segmen-evidence { background-color: color-mix(in srgb, var(--color-amber-500) 16%, transparent) !important; }
    .dark .segmen-evidence .segmen-meta { color: var(--color-amber-200) !important; }

    /* Segmen yang sedang diputar. */
    .segmen-playing { background-color: color-mix(in srgb, var(--color-accent) 8%, transparent) !important; }
    .segmen-playing .segmen-meta { color: var(--color-accent-content) !important; font-weight: 600; }
    .dark .segmen-playing { background-color: color-mix(in srgb, var(--color-accent) 16%, transparent) !important; }

    /* Daftar panjang (rapat 60+ menit): lewati render segmen di luar layar. */
    .segmen-item { content-visibility: auto; contain-intrinsic-size: auto 4rem; }

    /* Kontainer scroll mandiri kolom transkrip */
    .transcript-scroll-panel {
        /* Acuan posisi untuk teks sr-only di dalamnya; tanpa ini teks itu memanjangkan halaman. */
        position: relative;
        max-height: calc(100vh - 280px);
        min-height: 350px;
        overflow-y: auto;
        overscroll-behavior: contain;
    }
    /* Layar lebar: kolom kanan setinggi jendela, transkrip mengisi sisa tinggi di bawah pemutar. */
    @media (min-width: 64rem) {
        .transcript-scroll-panel {
            flex: 1 1 0%;
            max-height: none;
            min-height: 0;
        }
    }
    .transcript-scroll-panel::-webkit-scrollbar {
        width: 6px;
    }
    .transcript-scroll-panel::-webkit-scrollbar-track {
        background: transparent;
    }
    .transcript-scroll-panel::-webkit-scrollbar-thumb {
        background-color: rgba(156, 163, 175, 0.4);
        border-radius: 9999px;
    }
    .dark .transcript-scroll-panel::-webkit-scrollbar-thumb {
        background-color: rgba(113, 113, 122, 0.5);
    }
    </style>
    <div class="flex items-center justify-between border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
        <flux:heading size="lg" level="2">Transkrip</flux:heading>
        <button type="button" @click="autoFollow = !autoFollow" :aria-pressed="autoFollow ? 'true' : 'false'"
            :class="autoFollow ? 'bg-accent/10 text-accent-content' : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'"
            class="inline-flex min-h-7 items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium transition-colors"
            title="Gulir transkrip otomatis mengikuti posisi rekaman audio">
            <span aria-hidden="true" class="size-1.5 rounded-full" :class="autoFollow ? 'bg-accent' : 'bg-zinc-400'"></span>
            Ikuti audio
        </button>
    </div>
    <ol class="transcript-scroll-panel divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
        @forelse ($segments as $segment)
            <li id="segmen-{{ $segment->seq }}" wire:key="segmen-{{ $segment->seq }}" class="segmen-item">
                <button type="button" x-on:click="selectAndSeek({{ $segment->seq }}, {{ $segment->start_ms }})"
                    class="block w-full px-4 py-2.5 text-start" title="Putar audio dari segmen ini">
                    <span class="segmen-meta flex gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                        <span class="font-mono tabular-nums">{{ MeetingTimeFormatter::offset($segment->start_ms) }}</span>
                        <span class="font-medium">{{ $speakers->fullNameFor($segment->speaker?->label) }}</span>
                    </span>
                    <span class="segmen-body mt-1 block text-pretty text-zinc-800 dark:text-zinc-200">{{ $segment->text_clean }}</span>
                </button>
            </li>
        @empty
            <li class="px-4 py-6 text-center text-zinc-500 dark:text-zinc-400">Transkrip belum tersedia.</li>
        @endforelse
    </ol>
</div>
