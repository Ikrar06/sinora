@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

@php($segmentList = $segments->map(fn ($s) => ['seq' => $s->seq, 'start_ms' => $s->start_ms])->values()->all())

{{-- Gaya sorotan transkrip dengan kontras tinggi di mode terang maupun gelap --}}
<style>
/* Hover segmen transkrip biasa */
.segmen-item {
    transition: background-color 0.15s ease;
}
.segmen-item:hover:not(.segmen-playing):not(.segmen-evidence) {
    background-color: rgba(0, 0, 0, 0.04);
}
.dark .segmen-item:hover:not(.segmen-playing):not(.segmen-evidence) {
    background-color: rgba(255, 255, 255, 0.06);
}

/* Sorotan bukti (klik dari butir notula di kolom kiri) */
.segmen-evidence {
    background-color: #fefce8 !important;
    box-shadow: inset 3px 0 0 0 #d97706 !important;
}
.segmen-evidence .segmen-meta {
    color: #92400e !important;
}
.segmen-evidence .segmen-body {
    color: #451a03 !important;
}

.dark .segmen-evidence {
    background-color: rgba(217, 119, 6, 0.18) !important;
    box-shadow: inset 3px 0 0 0 #f59e0b !important;
}
.dark .segmen-evidence .segmen-meta {
    color: #fcd34d !important;
}
.dark .segmen-evidence .segmen-body {
    color: #fef3c7 !important;
}

/* Sorotan audio aktif saat diputar / diklik */
.segmen-playing {
    background-color: #f0f9ff !important;
    box-shadow: inset 3px 0 0 0 #0284c7 !important;
}
.segmen-playing .segmen-meta {
    color: #0369a1 !important;
}
.segmen-playing .segmen-body {
    color: #0c4a6e !important;
}

.dark .segmen-playing {
    background-color: rgba(2, 132, 199, 0.22) !important;
    box-shadow: inset 3px 0 0 0 #38bdf8 !important;
}
.dark .segmen-playing .segmen-meta {
    color: #7dd3fc !important;
}
.dark .segmen-playing .segmen-body {
    color: #ffffff !important;
}

/* Kontainer scroll mandiri kolom transkrip dengan efek memudar di tepi bawah */
.transcript-scroll-panel {
    max-height: calc(72vh - 120px) !important;
    min-height: 280px !important;
    overflow-y: auto !important;
    overscroll-behavior: contain;
    padding-bottom: 1.5rem !important;
    mask-image: linear-gradient(to bottom,
        black 0px,
        black calc(100% - 32px),
        transparent 100%
    );
    -webkit-mask-image: linear-gradient(to bottom,
        black 0px,
        black calc(100% - 32px),
        transparent 100%
    );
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

{{-- Sorotan bukti dari klik teks & pelacakan audio real-time saat diputar. --}}
<div class="rounded-lg border border-zinc-200 overflow-hidden dark:border-zinc-700"
    x-data="{
        marked: [],
        activePlayingSeq: null,
        autoFollow: true,
        segments: @js($segmentList),
        mark(seqs) {
            this.marked.forEach((el) => el.classList.remove('segmen-evidence'));
            if (!seqs || seqs.length === 0) {
                this.marked = [];
                return;
            }
            this.marked = seqs.map((seq) => document.getElementById('segmen-' + seq)).filter(Boolean);
            this.marked.forEach((el) => el.classList.add('segmen-evidence'));
            this.marked[0]?.scrollIntoView({ block: 'center', behavior: 'smooth' });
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
                    el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                }
            }
        }
    }"
    x-on:sorot-segmen.window="mark($event.detail.seqs)"
    x-on:audio-waktu.window="onAudioTime($event.detail.ms)">
    <div class="flex items-center justify-between border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
        <flux:heading size="lg" level="2">Transkrip</flux:heading>
        <button type="button" @click="autoFollow = !autoFollow"
            :class="autoFollow ? 'bg-sky-100 text-sky-800 dark:bg-sky-900/50 dark:text-sky-300' : 'bg-zinc-100 text-zinc-500 dark:bg-zinc-800'"
            class="rounded px-2 py-0.5 text-xs font-medium transition-colors"
            title="Gulir transkrip otomatis mengikuti posisi rekaman audio">
            <span x-text="autoFollow ? '● Ikuti audio' : '○ Manual'"></span>
        </button>
    </div>
    <ol class="transcript-scroll-panel divide-y divide-zinc-100 text-sm dark:divide-zinc-800">
        @forelse ($segments as $segment)
            <li id="segmen-{{ $segment->seq }}" wire:key="segmen-{{ $segment->seq }}"
                x-on:click="selectAndSeek({{ $segment->seq }}, {{ $segment->start_ms }})"
                class="segmen-item cursor-pointer px-4 py-2 transition-colors"
                title="Klik untuk putar audio dari segmen ini">
                <div class="segmen-meta flex gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                    <span class="font-mono">{{ MeetingTimeFormatter::offset($segment->start_ms) }}</span>
                    <span class="font-medium">{{ $speakers->nameFor($segment->speaker?->label) }}</span>
                </div>
                <p class="segmen-body mt-1 text-zinc-800 dark:text-zinc-200">{{ $segment->text_clean }}</p>
            </li>
        @empty
            <li class="px-4 py-6 text-center text-zinc-500 dark:text-zinc-400">Transkrip belum tersedia.</li>
        @endforelse
    </ol>
</div>
