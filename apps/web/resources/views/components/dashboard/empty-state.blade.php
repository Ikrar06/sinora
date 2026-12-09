@props(['message', 'aksi' => false])

{{-- Keadaan kosong daftar rapat: ikon dokumen dengan gelombang suara bernuansa ikon SINORA. --}}
<div class="flex flex-col items-center justify-center gap-3 px-6 py-14 text-center">
    <div class="relative">
        <div aria-hidden="true" class="absolute inset-0 -m-3 rounded-full bg-maroon-100/60 blur-xl dark:bg-maroon-500/20"></div>
        <div class="relative flex size-14 items-center justify-center rounded-2xl bg-white shadow-sm ring-1 ring-zinc-200 dark:bg-zinc-800 dark:ring-zinc-700">
            <svg aria-hidden="true" viewBox="0 0 24 24" class="size-7 text-maroon-700 dark:text-red-300" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>
                <path d="M9 12v4M12 10.5v7M15 13v2.5"/>
            </svg>
        </div>
    </div>
    <p class="max-w-sm text-sm text-zinc-500 dark:text-zinc-400">{{ $message }}</p>
    @if ($aksi)
        <flux:button size="sm" variant="primary" icon="plus" :href="route('meetings.create')" wire:navigate>Buat Notula Baru</flux:button>
    @endif
</div>
