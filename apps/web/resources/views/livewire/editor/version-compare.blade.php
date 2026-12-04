@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')
@use('App\Enums\MinuteSection')

@php
    $label = function ($m) use ($currentId) {
        $text = 'Versi '.$m->version;
        if ($m->version === 1 && $m->created_by === null) {
            $text .= ', draf asli AI';
        } elseif ($m->status !== App\Enums\MinuteStatus::Draft) {
            $text .= ', '.mb_strtolower($m->status->label());
        } elseif ($m->id === $currentId && $m->saved_at === null) {
            $text .= ', versi kerja';
        }

        return $text;
    };
    $total = $result['counts']['changed'] + $result['counts']['added'] + $result['counts']['removed'];
@endphp

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <flux:heading size="xl" level="1" class="break-words text-balance">Bandingkan versi notula</flux:heading>
            <flux:text>{{ $meeting->title }}</flux:text>
        </div>
        <flux:button icon="arrow-left" :href="route('meetings.editor', $meeting)" wire:navigate>Kembali ke editor</flux:button>
    </div>

    <div class="flex flex-wrap items-end gap-3 rounded-lg border border-zinc-200 px-4 py-3 dark:border-zinc-700">
        <div class="w-full sm:w-64">
            <flux:select wire:model.live="from" label="Versi lama" size="sm">
                @foreach ($minutes as $m)
                    <flux:select.option :value="$m->version">{{ $label($m) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <flux:icon.arrow-right variant="mini" class="mb-2 hidden size-5 text-zinc-400 sm:block" />
        <div class="w-full sm:w-64">
            <flux:select wire:model.live="to" label="Versi baru" size="sm">
                @foreach ($minutes as $m)
                    <flux:select.option :value="$m->version">{{ $label($m) }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
        <div class="flex flex-1 flex-wrap items-center justify-end gap-3">
            <flux:switch wire:model.live="showSame" label="Tampilkan yang tidak berubah" align="left" />
            @if ($canRestore)
                <flux:button size="sm" icon="arrow-uturn-left" wire:click="restore" data-test="pulihkan-versi"
                    wire:confirm="Pulihkan isi versi {{ $old->version }} ke versi kerja? Bila versi kerja sudah disunting, suntingannya disimpan dulu sebagai versi tersendiri sehingga tidak hilang.">Pulihkan versi {{ $old->version }}</flux:button>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm" role="status" data-test="ringkasan-perbedaan">
        @if ($old->is($new))
            <span class="text-zinc-500 dark:text-zinc-400">Pilih dua versi yang berbeda untuk dibandingkan.</span>
        @elseif ($total === 0)
            <span class="text-zinc-500 dark:text-zinc-400">Isi kedua versi sama.</span>
        @else
            <span><span class="font-semibold tabular-nums">{{ $result['counts']['changed'] }}</span> diubah</span>
            <span><span class="font-semibold tabular-nums">{{ $result['counts']['added'] }}</span> ditambah</span>
            <span><span class="font-semibold tabular-nums">{{ $result['counts']['removed'] }}</span> dihapus</span>
            <span class="flex items-center gap-3 text-xs text-zinc-500 dark:text-zinc-400">
                <span><del class="diff-del">teks dihapus</del></span>
                <span><ins class="diff-ins">teks ditambah</ins></span>
            </span>
        @endif
    </div>

    <div class="space-y-8">
        @foreach ($result['sections'] as $group)
            @php
                $rows = $group['rows'];
                $isNarrative = $group['section'] === MinuteSection::JalannyaRapat;
            @endphp
            <div class="space-y-3" wire:key="banding-{{ $group['section']->value }}">
                <flux:heading size="lg" level="2">{{ $group['section']->label() }}</flux:heading>
                <ol class="space-y-3">
                    @foreach ($rows as $row)
                        <li @class([
                            'rounded-lg border p-4',
                            'border-zinc-200 dark:border-zinc-700' => in_array($row['status'], ['same', 'changed'], true),
                            'border-green-300 bg-green-50/60 dark:border-green-900 dark:bg-green-950/25' => $row['status'] === 'added',
                            'border-red-300 bg-red-50/60 dark:border-red-900 dark:bg-red-950/25' => $row['status'] === 'removed',
                        ]) data-status="{{ $row['status'] }}">
                            <div class="mb-1.5 flex flex-wrap items-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
                                <span class="font-medium">{{ $isNarrative ? 'Paragraf' : 'Butir' }} {{ $row['no'] }}</span>
                                @if ($row['status'] === 'changed')
                                    <flux:badge size="sm" color="amber">Diubah</flux:badge>
                                @elseif ($row['status'] === 'added')
                                    <flux:badge size="sm" color="green">Ditambah</flux:badge>
                                @elseif ($row['status'] === 'removed')
                                    <flux:badge size="sm" color="red">Dihapus</flux:badge>
                                @endif
                            </div>
                            @php
                                $html = '';
                                foreach ($row['parts'] as $part) {
                                    $tag = $row['status'] === 'changed' ? ['del' => 'del', 'ins' => 'ins'][$part['op']] ?? null : null;
                                    $html .= $tag ? '<'.$tag.' class="diff-'.$tag.'">'.e($part['text']).'</'.$tag.'>' : e($part['text']);
                                }
                            @endphp
                            <p class="max-w-[70ch] break-words whitespace-pre-line text-pretty leading-relaxed">{!! $html !!}</p>
                            @if ($row['details'] !== [])
                                <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    @foreach ($row['details'] as $detail)
                                        <span>{{ $detail }}</span>
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        @endforeach
    </div>
</section>
