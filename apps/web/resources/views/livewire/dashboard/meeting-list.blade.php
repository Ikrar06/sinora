@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

<section class="w-full space-y-6">
    {{-- Sambutan bergradasi mengikuti ikon aplikasi, dengan ringkasan status utama yang juga menyaring daftar. --}}
    @php($ringkas = [
        \App\Enums\MeetingStatus::DraftReady,
        \App\Enums\MeetingStatus::AwaitingSignature,
        \App\Enums\MeetingStatus::Final,
    ])
    <div class="relative overflow-hidden rounded-2xl bg-sinora p-6 text-white ring-1 ring-inset ring-white/10 sm:p-8">
        <div aria-hidden="true" class="pointer-events-none absolute -end-16 -top-20 size-64 rounded-full bg-[#ff6a6f]/20 blur-3xl"></div>
        <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 top-0 h-24 bg-gradient-to-b from-white/10 to-transparent"></div>
        {{-- Motif gelombang samar di sisi kanan. --}}
        <div aria-hidden="true" class="pointer-events-none absolute end-6 top-1/2 hidden h-24 -translate-y-1/2 items-center gap-1.5 opacity-15 md:flex">
            @foreach ([30, 60, 90, 55, 100, 70, 40, 80, 50, 25] as $tinggi)
                <span class="w-1.5 rounded-full bg-white" style="height: {{ $tinggi }}%"></span>
            @endforeach
        </div>

        <div class="relative flex flex-wrap items-start justify-between gap-6">
            <div class="min-w-0">
                <p class="text-sm font-medium text-maroon-100">Selamat datang, {{ \Illuminate\Support\Str::of(auth()->user()->name)->before(' ') }}</p>
                <flux:heading size="xl" level="1" class="mt-1 !text-2xl !font-semibold !text-white teks-glow sm:!text-3xl">Daftar Rapat</flux:heading>
                <p class="mt-1 text-sm text-maroon-100">{{ $subtitle }}</p>
            </div>
            @can('create', \App\Models\Meeting::class)
                {{-- Di layar lebar menu samping sudah memuat Buat Notula Baru; tombol ini hanya untuk ponsel. --}}
                <div class="flex flex-wrap gap-2 lg:hidden">
                    <form method="POST" action="{{ route('meetings.quick') }}">
                        @csrf
                        <flux:button type="submit" icon="microphone">Rekam Sekarang</flux:button>
                    </form>
                    <flux:button variant="primary" icon="plus" :href="route('meetings.create')" wire:navigate>Buat Notula Baru</flux:button>
                </div>
            @endcan
        </div>

        <div class="relative mt-6 grid grid-cols-3 gap-2 sm:gap-3 md:max-w-2xl">
            @foreach ($ringkas as $item)
                <button type="button" wire:click="saring('{{ $item->value }}')" aria-pressed="{{ $status === $item->value ? 'true' : 'false' }}"
                    @class([
                        'kaca rounded-xl px-3 py-3 text-start transition hover:bg-white/15 sm:px-4',
                        'ring-2 ring-white/60' => $status === $item->value,
                    ])>
                    <span class="block text-2xl font-semibold tabular-nums">{{ $counts[$item->value] ?? 0 }}</span>
                    <span class="block text-xs font-medium text-maroon-100">{{ $item->label() }}</span>
                </button>
            @endforeach
        </div>
    </div>

    {{-- Saring per status (jumlah sesuai rapat yang terlihat oleh peran ini). --}}
    @php($total = array_sum($counts))
    <nav aria-label="Saring menurut status" class="-mx-1 overflow-x-auto" data-test="ringkasan">
        <ul class="flex min-w-max gap-1 border-b border-zinc-200 px-1 dark:border-zinc-700">
            @foreach (array_merge([null], $statuses) as $item)
                @php($nilai = $item?->value ?? '')
                @php($jumlah = $item ? ($counts[$item->value] ?? 0) : $total)
                @continue($item && $jumlah === 0 && $status !== $nilai)
                <li>
                    <button type="button" wire:click="saring('{{ $nilai }}')" aria-pressed="{{ $status === $nilai ? 'true' : 'false' }}"
                        @class([
                            '-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors',
                            'border-accent text-zinc-900 dark:text-white' => $status === $nilai,
                            'border-transparent text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200' => $status !== $nilai,
                        ])>
                        {{ $item?->label() ?? 'Semua' }}
                        <span @class([
                            'rounded-full px-1.5 py-0.5 text-xs tabular-nums',
                            'bg-accent text-accent-foreground' => $status === $nilai,
                            'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300' => $status !== $nilai,
                        ])>{{ $jumlah }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    </nav>

    <div class="max-w-md">
        <flux:input wire:model.live.debounce.300ms="search" label="Cari rapat" label:sr-only placeholder="Cari nama acara, tempat, atau pimpinan…" icon="magnifying-glass" aria-label="Cari rapat" />
    </div>

    {{-- Ponsel: daftar ringkas. --}}
    <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 sm:hidden dark:divide-zinc-700 dark:border-zinc-700">
        @forelse ($meetings as $meeting)
            <li wire:key="meeting-hp-{{ $meeting->id }}">
                <a href="{{ route('meetings.show', $meeting) }}" class="block space-y-1.5 px-4 py-3.5 hover:bg-zinc-50 dark:hover:bg-zinc-800/60" wire:navigate>
                    <div class="flex items-start justify-between gap-3">
                        <span class="min-w-0 font-medium break-words">{{ $meeting->title }}</span>
                        <x-meeting-status-badge :status="$meeting->status" />
                    </div>
                    <div class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ MeetingTimeFormatter::hariTanggal($meeting->date) }}, {{ MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label) }}
                    </div>
                    <div class="truncate text-sm text-zinc-500 dark:text-zinc-400">{{ $meeting->location }}</div>
                </a>
            </li>
        @empty
            <li class="px-4 py-8 text-center text-sm text-zinc-500 dark:text-zinc-400">{{ $emptyMessage }}</li>
        @endforelse
    </ul>

    {{-- Layar lebar: tabel. --}}
    <div class="hidden overflow-x-auto rounded-lg border border-zinc-200 sm:block dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Nama Acara</th>
                    <th scope="col" class="px-4 py-3 font-medium">Waktu & Tempat</th>
                    <th scope="col" class="hidden px-4 py-3 font-medium lg:table-cell">Pimpinan & Notulis</th>
                    <th scope="col" class="px-4 py-3 font-medium">Status</th>
                    <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($meetings as $meeting)
                    <tr wire:key="meeting-{{ $meeting->id }}" class="align-top hover:bg-zinc-50/70 dark:hover:bg-zinc-800/40">
                        <td class="max-w-xs px-4 py-3">
                            <a href="{{ route('meetings.show', $meeting) }}" class="font-medium break-words hover:underline" wire:navigate>{{ $meeting->title }}</a>
                            <div class="text-zinc-500 dark:text-zinc-400">Dibuat oleh {{ $meeting->creator->name }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div>{{ MeetingTimeFormatter::hariTanggal($meeting->date) }}</div>
                            <div class="text-zinc-500 dark:text-zinc-400">{{ MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label) }}</div>
                            <div class="text-zinc-500 dark:text-zinc-400">{{ $meeting->location }}</div>
                        </td>
                        <td class="hidden px-4 py-3 lg:table-cell">
                            <div>{{ $meeting->chair_name ?? '-' }}</div>
                            <div class="text-zinc-500 dark:text-zinc-400">Notulis: {{ $meeting->secretary->name }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                <x-meeting-status-badge :status="$meeting->status" />
                                @if ($meeting->published_documents_exists && ! $meeting->status->isFinal())
                                    <flux:badge size="sm" color="amber">Revisi</flux:badge>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-1">
                                <flux:button size="sm" variant="ghost" :href="route('meetings.show', $meeting)" wire:navigate>Lihat</flux:button>
                                @can('update', $meeting)
                                    <flux:button size="sm" variant="ghost" :href="route('meetings.edit', $meeting)" wire:navigate>Ubah</flux:button>
                                @endcan
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-zinc-500 dark:text-zinc-400">{{ $emptyMessage }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $meetings->links() }}
</section>
