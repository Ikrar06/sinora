@props(['item', 'first' => false, 'last' => false, 'addLabel' => 'Tambah di bawah'])

@php
    $deleteQuestion = $item->isUnresolvedFlag()
        ? 'Hapus bagian bertanda ini? Bagian ini tidak akan masuk notula, tetapi tetap tersimpan di riwayat versi.'
        : 'Hapus bagian ini dari notula? Isinya tetap tersimpan di riwayat versi.';
@endphp

{{-- Aksi penyuntingan satu bagian (UC-07 langkah 3), sebaris dengan keterangan kartu. Seret lewat pegangan (wire:sort)
     untuk tetikus; Naik dan Turun untuk papan ketik dan pembaca layar. Menghapus bagian bertanda membuka kuncinya.
     Perangkat bertetikus: aksi muncul saat kartu diarahkan, difokus, atau disorot; layar sentuh selalu menampilkannya. --}}
<div class="ms-auto flex items-center gap-0.5 transition-opacity [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-hover:opacity-100 [@media(hover:hover)]:group-focus-within:opacity-100 [@media(hover:hover)]:[.notula-card-active_&]:opacity-100"
    x-on:click.stop x-on:keydown.enter.stop>
    <flux:tooltip content="Sunting (atau klik dua kali kartu)" position="top">
        <flux:button size="xs" variant="ghost" icon="pencil-square" aria-label="Sunting" wire:click="edit({{ $item->id }})" />
    </flux:tooltip>
    <flux:tooltip :content="$addLabel" position="top">
        <flux:button size="xs" variant="ghost" icon="plus" :aria-label="$addLabel" wire:click="startNew('{{ $item->section->value }}', {{ $item->position }})" />
    </flux:tooltip>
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
    <span wire:sort:handle class="cursor-grab rounded p-1 text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200" title="Seret untuk mengubah urutan" aria-hidden="true">
        <flux:icon.bars-3 variant="micro" />
    </span>
</div>
