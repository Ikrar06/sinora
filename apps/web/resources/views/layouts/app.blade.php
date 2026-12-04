<x-layouts::app.sidebar :title="$title ?? null">
    <flux:main id="konten" tabindex="-1">
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
