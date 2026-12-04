@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Daftar Rapat</flux:heading>
            <flux:text>{{ $subtitle }}</flux:text>
        </div>
        @can('create', \App\Models\Meeting::class)
            <flux:button variant="primary" icon="plus" :href="route('meetings.create')" wire:navigate>Buat Notula Baru</flux:button>
        @endcan
    </div>

    {{-- Kartu ringkasan per status; klik untuk menyaring daftar. --}}
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4" data-test="ringkasan">
        @foreach ($ringkasan as $kartu)
            @php($aktif = $status === $kartu['status']->value)
            <button type="button" wire:click="saring('{{ $kartu['status']->value }}')" aria-pressed="{{ $aktif ? 'true' : 'false' }}"
                @class([
                    'flex items-center gap-3 rounded-xl border p-4 text-left transition hover:shadow-sm',
                    'border-accent ring-1 ring-accent' => $aktif,
                    'border-zinc-200 bg-white hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-600' => ! $aktif,
                ])>
                <span @class([
                    'flex size-10 shrink-0 items-center justify-center rounded-lg',
                    'bg-sky-100 text-sky-700 dark:bg-sky-900/50 dark:text-sky-300' => $kartu['warna'] === 'sky',
                    'bg-amber-100 text-amber-700 dark:bg-amber-900/50 dark:text-amber-300' => $kartu['warna'] === 'amber',
                    'bg-violet-100 text-violet-700 dark:bg-violet-900/50 dark:text-violet-300' => $kartu['warna'] === 'violet',
                    'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300' => $kartu['warna'] === 'emerald',
                ])>
                    <flux:icon :name="$kartu['icon']" class="size-5" />
                </span>
                <span class="min-w-0">
                    <span class="block text-2xl font-semibold tabular-nums leading-tight">{{ $counts[$kartu['status']->value] ?? 0 }}</span>
                    <span class="block text-sm leading-snug text-zinc-600 dark:text-zinc-400">{{ $kartu['label'] }}</span>
                </span>
            </button>
        @endforeach
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <div class="sm:col-span-2">
            <flux:input wire:model.live.debounce.300ms="search" label="Cari" placeholder="Nama acara, tempat, atau pimpinan" icon="magnifying-glass" />
        </div>
        <flux:select wire:model.live="status" label="Status">
            <flux:select.option value="">Semua status</flux:select.option>
            @foreach ($statuses as $item)
                <flux:select.option value="{{ $item->value }}">{{ $item->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                <tr>
                    <th class="px-4 py-3 font-medium">Nama Acara</th>
                    <th class="px-4 py-3 font-medium">Waktu & Tempat</th>
                    <th class="px-4 py-3 font-medium">Pimpinan & Notulis</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($meetings as $meeting)
                    <tr wire:key="meeting-{{ $meeting->id }}">
                        <td class="px-4 py-3">
                            <a href="{{ route('meetings.show', $meeting) }}" class="font-medium hover:underline" wire:navigate>{{ $meeting->title }}</a>
                            <div class="text-zinc-500 dark:text-zinc-400">Dibuat oleh {{ $meeting->creator->name }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div>{{ MeetingTimeFormatter::hariTanggal($meeting->date) }}</div>
                            <div class="text-zinc-500 dark:text-zinc-400">{{ MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label) }}</div>
                            <div class="text-zinc-500 dark:text-zinc-400">{{ $meeting->location }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div>{{ $meeting->chair_name ?? '-' }}</div>
                            <div class="text-zinc-500 dark:text-zinc-400">Notulis: {{ $meeting->secretary->name }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <x-meeting-status-badge :status="$meeting->status" />
                            @if ($meeting->published_documents_exists && ! $meeting->status->isFinal())
                                <flux:badge size="sm" color="amber" class="ms-1">Revisi</flux:badge>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">
                                <flux:button size="sm" :href="route('meetings.show', $meeting)" wire:navigate>Lihat</flux:button>
                                @can('update', $meeting)
                                    <flux:button size="sm" :href="route('meetings.edit', $meeting)" wire:navigate>Ubah</flux:button>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-zinc-500 dark:text-zinc-400">{{ $emptyMessage }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $meetings->links() }}
</section>
