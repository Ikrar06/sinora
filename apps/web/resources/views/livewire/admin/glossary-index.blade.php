<section class="w-full space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Glosarium Istilah</flux:heading>
            <flux:text>Istilah, singkatan, dan nama yang dipakai layanan AI untuk mengoreksi penulisan transkrip, tanpa menambah informasi baru.</flux:text>
        </div>
        <flux:button icon="arrow-down-tray" wire:click="export">Ekspor CSV</flux:button>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <form wire:submit="save" class="space-y-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg" level="2">{{ $editingId ? 'Ubah istilah' : 'Tambah istilah' }}</flux:heading>
            <flux:input wire:model="term" label="Istilah" placeholder="Contoh: Brida" required />
            <flux:input wire:model="note" label="Keterangan" placeholder="Contoh: Badan Riset dan Inovasi Daerah" />
            <div class="flex gap-3">
                <flux:button variant="primary" type="submit">{{ $editingId ? 'Simpan perubahan' : 'Tambah' }}</flux:button>
                @if ($editingId)
                    <flux:button type="button" wire:click="cancel">Batal</flux:button>
                @endif
            </div>
        </form>

        <form wire:submit="import" class="space-y-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading size="lg" level="2">Impor CSV</flux:heading>
            <flux:text>Kolom <code>istilah,keterangan</code> (koma atau titik koma). Istilah yang sudah ada diperbarui keterangannya.</flux:text>
            <x-file-picker wire:model="csv" label="Berkas CSV" accept=".csv,text/csv,text/plain" />
            <flux:button type="submit">Impor</flux:button>
        </form>
    </div>

    <flux:input wire:model.live.debounce.300ms="search" placeholder="Cari istilah atau keterangan…" aria-label="Cari istilah" icon="magnifying-glass" class="max-w-md" />

    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                <tr>
                    <th class="px-4 py-3 font-medium">Istilah</th>
                    <th class="px-4 py-3 font-medium">Keterangan</th>
                    <th class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($terms as $item)
                    <tr wire:key="term-{{ $item->id }}">
                        <td class="px-4 py-3 font-medium">{{ $item->term }}</td>
                        <td class="px-4 py-3">{{ $item->note ?? '-' }}</td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">
                                <flux:button size="sm" wire:click="edit({{ $item->id }})">Ubah</flux:button>
                                <flux:button size="sm" variant="ghost" class="text-red-700! dark:text-red-400!" wire:click="delete({{ $item->id }})" wire:confirm="Hapus istilah {{ $item->term }}?">Hapus</flux:button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="px-4 py-6 text-center text-zinc-500">Glosarium masih kosong.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $terms->links() }}
</section>
