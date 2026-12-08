@props(['steps'])
{{-- Langkah pemrosesan AI (StageLabel::steps): selesai, berjalan, gagal, menunggu. --}}
<ol class="grid grid-cols-3 gap-x-2 gap-y-3 sm:grid-cols-6" data-test="langkah-ai">
    @foreach ($steps as $step)
        <li class="flex flex-col items-center gap-1.5 text-center" data-state="{{ $step['state'] }}" @if ($step['state'] === 'berjalan') aria-current="step" @endif>
            <span @class([
                'flex size-8 items-center justify-center rounded-full border-2 text-xs font-semibold',
                'border-accent bg-accent text-accent-foreground glow-sinora' => $step['state'] === 'selesai',
                'border-accent bg-white text-accent-content ring-4 ring-accent/20 motion-safe:animate-pulse dark:bg-zinc-900' => $step['state'] === 'berjalan',
                'border-red-600 bg-red-600 text-white' => $step['state'] === 'gagal',
                'border-zinc-300 bg-white text-zinc-400 dark:border-zinc-600 dark:bg-zinc-900' => $step['state'] === 'menunggu',
            ])>
                @if ($step['state'] === 'selesai')
                    <flux:icon.check variant="micro" />
                @elseif ($step['state'] === 'gagal')
                    <flux:icon.x-mark variant="micro" />
                @else
                    {{ $loop->iteration }}
                @endif
            </span>
            <span @class([
                'text-xs leading-tight',
                'font-semibold text-zinc-900 dark:text-white' => in_array($step['state'], ['berjalan', 'gagal'], true),
                'text-zinc-600 dark:text-zinc-300' => $step['state'] === 'selesai',
                'text-zinc-400 dark:text-zinc-500' => $step['state'] === 'menunggu',
            ])>{{ $step['label'] }}<span class="sr-only">, {{ $step['state'] }}</span></span>
        </li>
    @endforeach
</ol>
