@props(['item', 'canEdit' => false])

@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')
@use('App\Enums\FlagReason')

{{-- Status bagian bertanda (KF-11, A6.4). @click.stop agar tombol tidak ikut memicu sorotan kartu. --}}
@if ($item->flagged)
    @if ($item->confirmed_at === null)
        <div class="mt-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-700 dark:bg-amber-900/30" @click.stop>
            <p class="font-medium text-amber-900 dark:text-amber-100">Perlu ditinjau: {{ FlagReason::labelFor($item->flag_reason) }}</p>
            @if ($canEdit)
                <flux:button size="sm" class="mt-2" wire:click="confirm({{ $item->id }})"
                    wire:confirm="Konfirmasi bahwa isi bagian ini sudah Anda periksa terhadap rekaman?">Konfirmasi</flux:button>
            @endif
        </div>
    @else
        <div class="mt-3 rounded-md border border-green-300 bg-green-50 p-3 text-sm dark:border-green-800 dark:bg-green-900/30" @click.stop>
            <p class="text-green-900 dark:text-green-100">
                Dikonfirmasi{{ $item->confirmer ? ' oleh '.$item->confirmer->name : '' }}, {{ MeetingTimeFormatter::stempel($item->confirmed_at) }}.
            </p>
            @if ($canEdit)
                <button type="button" class="mt-1 text-xs text-green-900 underline dark:text-green-100" wire:click="unconfirm({{ $item->id }})">Batalkan konfirmasi</button>
            @endif
        </div>
    @endif
@endif
