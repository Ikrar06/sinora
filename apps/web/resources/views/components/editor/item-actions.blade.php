@props(['item', 'first' => false, 'last' => false, 'addLabel' => 'Tambah di bawah'])

@php
    $deleteQuestion = $item->isUnresolvedFlag()
        ? 'Hapus bagian bertanda ini? Bagian ini tidak akan masuk notula, tetapi tetap tersimpan di riwayat versi.'
        : 'Hapus bagian ini dari notula? Isinya tetap tersimpan di riwayat versi.';
@endphp

{{-- Aksi penyuntingan satu bagian (UC-07 langkah 3). Seret lewat pegangan (wire:sort) untuk tetikus; tombol Naik dan
     Turun untuk papan ketik dan pembaca layar. Menghapus bagian bertanda membuka kuncinya (UC-07 alur pengecualian). --}}
<div class="mt-3 flex flex-wrap items-center gap-1 border-t border-zinc-100 pt-2 dark:border-zinc-800" x-on:click.stop x-on:keydown.enter.stop>
    <span wire:sort:handle class="cursor-grab rounded p-1 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200" title="Seret untuk mengubah urutan" aria-hidden="true">
        <flux:icon.bars-3 variant="micro" />
    </span>
    <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="edit({{ $item->id }})">Sunting</flux:button>
    <flux:button size="xs" variant="ghost" icon="plus" wire:click="startNew('{{ $item->section->value }}', {{ $item->position }})">{{ $addLabel }}</flux:button>
    <span class="ms-auto flex items-center gap-0.5">
        <flux:tooltip content="Naik" position="top">
            <flux:button size="xs" variant="ghost" icon="arrow-up" aria-label="Naik" wire:click="moveUp({{ $item->id }})" :disabled="$first" />
        </flux:tooltip>
        <flux:tooltip content="Turun" position="top">
            <flux:button size="xs" variant="ghost" icon="arrow-down" aria-label="Turun" wire:click="moveDown({{ $item->id }})" :disabled="$last" />
        </flux:tooltip>
        <flux:tooltip content="Hapus" position="top">
            <flux:button size="xs" variant="ghost" icon="trash" aria-label="Hapus" class="text-red-700! dark:text-red-400!" wire:click="delete({{ $item->id }})"
                wire:confirm="{{ $deleteQuestion }}" />
        </flux:tooltip>
    </span>
</div>
