@props(['item', 'canEdit' => false])

@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')
@use('App\Enums\FlagReason')

{{-- Status bagian bertanda (KF-11, A6.4). @click.stop agar tombol tidak ikut memicu sorotan kartu. --}}
@if ($item->flagged)
    @if ($item->confirmed_at === null)
        <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm" @click.stop>
            <p class="flex items-center gap-1.5 font-medium text-amber-800 dark:text-amber-200">
                <flux:icon.exclamation-triangle variant="mini" class="size-4 shrink-0" />
                Perlu ditinjau: {{ FlagReason::labelFor($item->flag_reason) }}
            </p>
            @if ($canEdit)
                {{-- Tanpa dialog: konfirmasi dapat dibatalkan lewat "Batalkan konfirmasi". --}}
                <flux:button size="xs" variant="primary" icon="check" wire:click="confirm({{ $item->id }})">Konfirmasi</flux:button>
            @endif
        </div>
    @else
        <div class="mt-3 text-sm" @click.stop>
            <p class="flex items-center gap-1.5 text-green-800 dark:text-green-300">
                <flux:icon.check-circle variant="mini" class="size-4 shrink-0" />
                Dikonfirmasi{{ $item->confirmer ? ' oleh '.$item->confirmer->name : '' }}, {{ MeetingTimeFormatter::stempel($item->confirmed_at) }}.
            </p>
            @if ($canEdit)
                <button type="button" class="ms-5.5 mt-1 text-xs text-zinc-600 underline underline-offset-2 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-zinc-100" wire:click="unconfirm({{ $item->id }})">Batalkan konfirmasi</button>
            @endif
        </div>
    @endif
@endif
