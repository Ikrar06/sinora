@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center">
            <x-app-logo-icon decorative class="size-8 drop-shadow-[0_4px_10px_rgb(166_64_64/0.45)]" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center">
            <x-app-logo-icon decorative class="size-8 drop-shadow-[0_4px_10px_rgb(166_64_64/0.45)]" />
        </x-slot>
    </flux:brand>
@endif
