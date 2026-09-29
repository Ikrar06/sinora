{{-- Isian bagian baru (UC-07 langkah 3). Bagian baru tersimpan begitu isinya tidak kosong. --}}
<div class="rounded-lg border border-dashed border-sky-400 p-4 dark:border-sky-600" wire:key="bagian-baru">
    <x-editor.item-form :label="$label" :follow-up="$followUp ?? false" is-new />
</div>
