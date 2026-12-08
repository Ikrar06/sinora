@props([
    'sidebar' => false,
])

{{-- Di 32 px dipakai tanda vektor versi kecil (favicon.svg, pas di grid piksel); ikon kaca PNG hanya
     tajam di 44 px ke atas (lihat x-app-logo-icon). --}}
@if($sidebar)
    <flux:sidebar.brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center">
            <img src="/favicon.svg" alt="" aria-hidden="true" width="32" height="32" draggable="false" class="size-8 shrink-0 select-none drop-shadow-[0_3px_8px_rgb(166_64_64/0.4)]">
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center">
            <img src="/favicon.svg" alt="" aria-hidden="true" width="32" height="32" draggable="false" class="size-8 shrink-0 select-none drop-shadow-[0_3px_8px_rgb(166_64_64/0.4)]">
        </x-slot>
    </flux:brand>
@endif
