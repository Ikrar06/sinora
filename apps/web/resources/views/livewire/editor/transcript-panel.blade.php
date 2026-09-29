@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

{{-- Sorotan dijalankan langsung pada elemen (bukan binding per segmen) agar tetap ringan untuk ribuan segmen. --}}
<div class="rounded-lg border border-zinc-200 dark:border-zinc-700"
    x-data="{
        marked: [],
        mark(seqs) {
            this.marked.forEach((el) => el.classList.remove('bg-amber-100', 'dark:bg-amber-900/40'));
            this.marked = seqs.map((seq) => document.getElementById('segmen-' + seq)).filter(Boolean);
            this.marked.forEach((el) => el.classList.add('bg-amber-100', 'dark:bg-amber-900/40'));
            this.marked[0]?.scrollIntoView({ block: 'center', behavior: 'smooth' });
        },
    }"
    x-on:sorot-segmen.window="mark($event.detail.seqs)">
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
        <flux:heading size="lg" level="2">Transkrip</flux:heading>
    </div>
    <ol class="max-h-[70vh] divide-y divide-zinc-100 overflow-y-auto text-sm dark:divide-zinc-800">
        @forelse ($segments as $segment)
            <li id="segmen-{{ $segment->seq }}" wire:key="segmen-{{ $segment->seq }}" class="px-4 py-2 transition-colors">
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
