@props(['message', 'aksi' => false])

{{-- Keadaan kosong daftar rapat: pesan dan, bila memang belum ada rapat, langkah berikutnya. --}}
<div class="flex flex-col items-center justify-center gap-4 px-6 py-14 text-center">
    <p class="max-w-sm text-sm text-zinc-500 dark:text-zinc-400">{{ $message }}</p>
    @if ($aksi)
        <flux:button size="sm" variant="primary" icon="plus" :href="route('meetings.create')" wire:navigate>Buat Notula Baru</flux:button>
    @endif
</div>
