@props(['label' => null, 'description' => null])

@php($model = $attributes->wire('model')->value())
@php($id = 'berkas-'.($model ?: \Illuminate\Support\Str::random(6)))

{{-- Pemilih berkas berbahasa Indonesia: input asli disembunyikan secara visual (tetap bisa
     difokus dan dibaca pembaca layar) karena teks "Choose file" bawaan peramban tidak bisa diterjemahkan. --}}
<div x-data="{ nama: '' }" class="grid gap-2">
    @if ($label)
        <label for="{{ $id }}" class="text-sm font-medium text-zinc-800 dark:text-white">{{ $label }}</label>
    @endif
    @if ($description)
        <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $description }}</p>
    @endif
    <div class="flex min-w-0 items-center gap-3">
        <label class="relative inline-flex h-10 shrink-0 cursor-pointer items-center gap-2 rounded-lg border border-zinc-200 bg-white px-4 text-sm font-medium text-zinc-800 shadow-xs hover:bg-zinc-50 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-accent dark:border-zinc-600 dark:bg-zinc-800 dark:text-white dark:hover:bg-zinc-700">
            <flux:icon.paper-clip variant="micro" class="size-4" />
            Pilih berkas
            <input id="{{ $id }}" type="file" class="sr-only" {{ $attributes }}
                x-on:change="nama = $event.target.files[0]?.name ?? ''">
        </label>
        <span class="truncate text-sm text-zinc-500 dark:text-zinc-400" x-text="nama || 'Belum ada berkas dipilih'">Belum ada berkas dipilih</span>
    </div>
    @if ($model)
        @error($model)
            <p class="text-sm font-medium text-red-700 dark:text-red-400" role="alert">{{ $message }}</p>
        @enderror
    @endif
</div>
