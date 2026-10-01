@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

@php($segmentList = $segments->map(fn ($s) => ['seq' => $s->seq, 'start_ms' => $s->start_ms])->values()->all())

{{-- Sorotan bukti dari klik teks & pelacakan audio real-time saat diputar. --}}
<div class="rounded-lg border border-zinc-200 dark:border-zinc-700"
    x-data="{
        marked: [],
        activePlayingSeq: null,
        autoFollow: true,
        segments: @js($segmentList),
        mark(seqs) {
            this.marked.forEach((el) => el.classList.remove('bg-amber-100', 'dark:bg-amber-900/40'));
            this.marked = seqs.map((seq) => document.getElementById('segmen-' + seq)).filter(Boolean);
            this.marked.forEach((el) => el.classList.add('bg-amber-100', 'dark:bg-amber-900/40'));
            this.marked[0]?.scrollIntoView({ block: 'center', behavior: 'smooth' });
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
                    const prev = document.getElementById('segmen-' + this.activePlayingSeq);
                    prev?.classList.remove('ring-2', 'ring-inset', 'ring-sky-500', 'bg-sky-50', 'dark:bg-sky-950/40');
                }
                this.activePlayingSeq = current;
                const el = document.getElementById('segmen-' + current);
                if (el) {
                    el.classList.add('ring-2', 'ring-inset', 'ring-sky-500', 'bg-sky-50', 'dark:bg-sky-950/40');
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
    <ol class="max-h-[calc(75vh-140px)] min-h-[300px] divide-y divide-zinc-100 overflow-y-auto text-sm dark:divide-zinc-800">
        @forelse ($segments as $segment)
            <li id="segmen-{{ $segment->seq }}" wire:key="segmen-{{ $segment->seq }}"
                x-on:click="$dispatch('seek-audio', { time: {{ $segment->start_ms }} / 1000 })"
                class="cursor-pointer px-4 py-2 transition-colors hover:bg-zinc-50 dark:hover:bg-zinc-800/60"
                title="Klik untuk putar audio dari segmen ini">
                <div class="flex gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                    <span class="font-mono">{{ MeetingTimeFormatter::offset($segment->start_ms) }}</span>
                    <span class="font-medium">{{ $speakers->nameFor($segment->speaker?->label) }}</span>
                </div>
                <p class="mt-1">{{ $segment->text_clean }}</p>
            </li>
        @empty
            <li class="px-4 py-6 text-center text-zinc-500 dark:text-zinc-400">Transkrip belum tersedia.</li>
        @endforelse
    </ol>
</div>
