{{-- Kelola topik (KF-23). Tampil di tab Rincian bila ada topik pada versi kerja. --}}
<div>
    @if ($topics->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-zinc-200 pb-4 dark:border-zinc-700">
            <flux:text class="text-sm">{{ $topics->count() }} topik hasil deteksi pada versi kerja ini.</flux:text>
            <flux:modal.trigger name="kelola-topik">
                <flux:button size="sm" icon="tag" data-test="buka-kelola-topik">Kelola topik</flux:button>
            </flux:modal.trigger>
        </div>

        <flux:modal name="kelola-topik" class="w-full md:w-2xl" x-on:close="$wire.cancel()">
            <div class="space-y-5">
                <div class="space-y-2">
                    <flux:heading size="lg">Kelola topik</flux:heading>
                    <flux:text>Ubah nama topik, gabungkan topik yang sama, atau pisahkan sebagian butir ke topik baru. Perubahan berlaku di versi kerja; versi yang sudah disimpan tidak berubah.</flux:text>
                </div>

                <ol class="divide-y divide-zinc-200 border-y border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach ($topics as $topic)
                        @php($butir = $itemsByTopic[$topic->id])
                        <li wire:key="topik-{{ $topic->id }}" class="space-y-3 py-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-medium break-words">{{ $topic->title }}</div>
                                    <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $butir->count() }} butir</div>
                                </div>
                                @if ($topicId !== $topic->id)
                                    <div class="flex flex-wrap gap-1">
                                        <flux:button size="xs" variant="ghost" wire:click="open('rename', {{ $topic->id }})">Ubah nama</flux:button>
                                        @if ($topics->count() > 1)
                                            <flux:button size="xs" variant="ghost" wire:click="open('merge', {{ $topic->id }})">Gabungkan</flux:button>
                                        @endif
                                        @if ($butir->count() > 1)
                                            <flux:button size="xs" variant="ghost" wire:click="open('split', {{ $topic->id }})">Pisahkan</flux:button>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            @if ($topicId === $topic->id && $mode === 'rename')
                                <form wire:submit="rename" novalidate class="space-y-3">
                                    <flux:input wire:model="title" label="Nama topik" maxlength="255" required autofocus />
                                    <div class="flex justify-end gap-2">
                                        <flux:button size="sm" variant="ghost" type="button" wire:click="cancel">Batal</flux:button>
                                        <flux:button size="sm" variant="primary" type="submit">Simpan nama</flux:button>
                                    </div>
                                </form>
                            @elseif ($topicId === $topic->id && $mode === 'merge')
                                <form wire:submit="merge" novalidate class="space-y-3">
                                    <flux:select wire:model="targetId" label="Gabungkan ke topik" placeholder="Pilih topik tujuan…">
                                        @foreach ($topics as $other)
                                            @continue($other->id === $topic->id)
                                            <flux:select.option :value="$other->id">{{ $other->title }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:text class="text-xs">Semua butir topik ini dipindahkan ke topik tujuan, lalu topik ini tidak tampil lagi.</flux:text>
                                    <flux:error name="title" />
                                    <div class="flex justify-end gap-2">
                                        <flux:button size="sm" variant="ghost" type="button" wire:click="cancel">Batal</flux:button>
                                        <flux:button size="sm" variant="primary" type="submit">Gabungkan</flux:button>
                                    </div>
                                </form>
                            @elseif ($topicId === $topic->id && $mode === 'split')
                                <form wire:submit="split" novalidate class="space-y-3">
                                    <flux:input wire:model="title" label="Nama topik baru" maxlength="255" required autofocus />
                                    <flux:checkbox.group wire:model="splitItems" label="Butir yang dipindahkan ke topik baru">
                                        @foreach ($butir as $item)
                                            <flux:checkbox :value="$item->id" :label="\Illuminate\Support\Str::limit($speakers->replaceIn($item->text), 140)" wire:key="pisah-{{ $item->id }}" />
                                        @endforeach
                                    </flux:checkbox.group>
                                    <div class="flex justify-end gap-2">
                                        <flux:button size="sm" variant="ghost" type="button" wire:click="cancel">Batal</flux:button>
                                        <flux:button size="sm" variant="primary" type="submit">Pisahkan</flux:button>
                                    </div>
                                </form>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </flux:modal>
    @endif
</div>
