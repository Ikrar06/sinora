@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')
@use('App\Enums\MeetingStatus')

@php
    $total = array_sum($counts);
    // Tombol Buat Notula Baru di keadaan kosong hanya bila memang belum ada rapat (bukan hasil saringan).
    $aksiKosong = $search === '' && $status === '' && auth()->user()->can('create', \App\Models\Meeting::class);
    // Durasi ringkas: "2 jam 5 menit", "45 menit", atau "kurang dari 1 menit".
    $durasi = function (int $ms): string {
        $menit = intdiv($ms, 60000);
        if ($menit < 1) {
            return 'kurang dari 1 menit';
        }
        $jam = intdiv($menit, 60);
        $sisa = $menit % 60;

        return trim(($jam > 0 ? $jam.' jam ' : '').($sisa > 0 ? $sisa.' menit' : ''));
    };
    $kartu = [
        ['label' => 'Draf siap ditinjau', 'status' => MeetingStatus::DraftReady, 'ikon' => 'document-text', 'warna' => 'sky', 'ket' => 'Hasil AI menunggu suntingan'],
        ['label' => 'Menunggu tanda tangan', 'status' => MeetingStatus::AwaitingSignature, 'ikon' => 'pencil-square', 'warna' => 'violet', 'ket' => 'Notula diajukan ke pimpinan'],
        ['label' => 'Notula final', 'status' => MeetingStatus::Final, 'ikon' => 'check-badge', 'warna' => 'emerald', 'ket' => 'Terbit dengan PDF dan kode verifikasi'],
    ];
    $warnaKartu = [
        'sky' => 'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-500/10 dark:text-sky-300 dark:ring-sky-500/20',
        'violet' => 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-500/20',
        'emerald' => 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/20',
    ];
@endphp

<section class="w-full space-y-6">
    {{-- Sambutan: gelombang vektor (public/images/gelombang.svg, tajam di lebar berapa pun) dengan motif
         yang sama seperti gambar login, ditambah jumlah rekaman yang sudah diolah AI. --}}
    <div class="relative overflow-hidden rounded-2xl bg-[#220507] px-6 py-7 text-white ring-1 ring-inset ring-white/10 sm:px-8 sm:py-9">
        <img src="/images/gelombang.svg" alt="" aria-hidden="true"
            class="pointer-events-none absolute inset-0 size-full object-cover object-center opacity-70 sm:object-right sm:opacity-100">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#220507] via-[#220507]/60 to-transparent sm:via-[#220507]/25"></div>

        <div class="relative flex flex-wrap items-end justify-between gap-6">
            <div class="min-w-0">
                <p class="text-sm font-medium text-maroon-100">Selamat datang, {{ \Illuminate\Support\Str::of(auth()->user()->name)->before(' ') }}</p>
                <flux:heading size="xl" level="1" class="mt-1 !text-2xl !font-semibold !text-white teks-glow sm:!text-3xl">Daftar Rapat</flux:heading>
                <p class="mt-1 text-sm text-maroon-100">{{ $subtitle }}</p>
            </div>
            <div class="hidden flex-col items-end gap-3 lg:flex">
                <p class="kaca rounded-full px-3.5 py-1.5 text-xs font-medium text-white/90">{{ MeetingTimeFormatter::hariTanggal(now()) }}</p>
                @if ($recordedMs > 0)
                    <div class="kaca flex items-center gap-3 rounded-xl px-4 py-2.5" data-test="rekaman-diolah">
                        <span class="flex size-9 items-center justify-center rounded-lg bg-white/10"><flux:icon.microphone class="size-5 text-white" /></span>
                        <div>
                            <div class="text-lg font-semibold leading-tight tabular-nums">{{ $durasi($recordedMs) }}</div>
                            <div class="text-xs text-maroon-100">rekaman rapat diolah AI</div>
                        </div>
                    </div>
                @endif
            </div>
            @can('create', \App\Models\Meeting::class)
                {{-- Di layar lebar menu samping sudah memuat Buat Notula Baru; tombol ini hanya untuk ponsel. --}}
                <div class="flex w-full flex-wrap gap-2 lg:hidden">
                    <form method="POST" action="{{ route('meetings.quick') }}">
                        @csrf
                        <flux:button type="submit" icon="microphone">Rekam Sekarang</flux:button>
                    </form>
                    <flux:button variant="primary" icon="plus" :href="route('meetings.create')" wire:navigate>Buat Notula Baru</flux:button>
                </div>
            @endcan
        </div>
    </div>

    {{-- Kartu ringkasan. Kartu status menyaring daftar seperti tab di bawahnya. --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-test="kartu-ringkasan">
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between gap-2">
                <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Rapat bulan ini</span>
                <span class="flex size-8 items-center justify-center rounded-lg bg-maroon-50 text-maroon-700 ring-1 ring-inset ring-maroon-200 dark:bg-maroon-500/15 dark:text-red-300 dark:ring-maroon-500/30">
                    <flux:icon.calendar-days class="size-4" />
                </span>
            </div>
            <div class="mt-2 text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $thisMonth }}</div>
            <div class="mt-1 hidden text-xs text-zinc-500 sm:block dark:text-zinc-400">dari {{ $total }} rapat tercatat</div>
        </div>
        @foreach ($kartu as $k)
            @php($aktif = $status === $k['status']->value)
            <button type="button" wire:click="saring('{{ $k['status']->value }}')" aria-pressed="{{ $aktif ? 'true' : 'false' }}"
                @class([
                    'group rounded-xl border bg-white p-4 text-left transition hover:-translate-y-0.5 hover:shadow-md dark:bg-zinc-900',
                    'border-accent ring-1 ring-accent' => $aktif,
                    'border-zinc-200 hover:border-zinc-300 dark:border-zinc-700 dark:hover:border-zinc-600' => ! $aktif,
                ])>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-sm font-medium text-zinc-500 dark:text-zinc-400">{{ $k['label'] }}</span>
                    <span class="flex size-8 items-center justify-center rounded-lg ring-1 ring-inset {{ $warnaKartu[$k['warna']] }}">
                        <flux:icon :name="$k['ikon']" class="size-4" />
                    </span>
                </div>
                <div class="mt-2 text-3xl font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $counts[$k['status']->value] ?? 0 }}</div>
                <div class="mt-1 hidden text-xs text-zinc-500 sm:block dark:text-zinc-400">{{ $k['ket'] }}</div>
            </button>
        @endforeach
    </div>

    {{-- Saring per status (jumlah sesuai rapat yang terlihat oleh peran ini) dan pencarian. --}}
    <div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-3 border-b border-zinc-200 dark:border-zinc-700">
        <nav aria-label="Saring menurut status" class="-mx-1 -mb-px max-w-full overflow-x-auto" data-test="ringkasan">
            <ul class="flex min-w-max gap-1 px-1">
                @foreach (array_merge([null], $statuses) as $item)
                    @php($nilai = $item?->value ?? '')
                    @php($jumlah = $item ? ($counts[$item->value] ?? 0) : $total)
                    @continue($item && $jumlah === 0 && $status !== $nilai)
                    <li>
                        <button type="button" wire:click="saring('{{ $nilai }}')" aria-pressed="{{ $status === $nilai ? 'true' : 'false' }}"
                            @class([
                                'inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm font-medium transition-colors',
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
        <div class="mb-2 w-full sm:w-80">
            <flux:input size="sm" wire:model.live.debounce.300ms="search" label="Cari rapat" label:sr-only placeholder="Cari acara, tempat, pimpinan…" icon="magnifying-glass" aria-label="Cari rapat" clearable />
        </div>
    </div>

    {{-- Ponsel: daftar ringkas. --}}
    <ul class="space-y-2 sm:hidden">
        @forelse ($meetings as $meeting)
            <li wire:key="meeting-hp-{{ $meeting->id }}">
                <a href="{{ route('meetings.show', $meeting) }}" class="flex gap-3 rounded-xl border border-zinc-200 bg-white p-3.5 transition hover:border-zinc-300 hover:shadow-sm dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-600" wire:navigate>
                    <x-dashboard.date-tile :date="$meeting->date" />
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex items-start justify-between gap-2">
                            <span class="min-w-0 font-medium break-words">{{ $meeting->title }}</span>
                            <x-meeting-status-badge :status="$meeting->status" />
                        </div>
                        <div class="text-sm text-zinc-500 dark:text-zinc-400">{{ MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label) }}</div>
                        @if (filled($meeting->location))
                            <div class="truncate text-sm text-zinc-500 dark:text-zinc-400">{{ $meeting->location }}</div>
                        @endif
                    </div>
                </a>
            </li>
        @empty
            <li><x-dashboard.empty-state :message="$emptyMessage" :aksi="$aksiKosong" /></li>
        @endforelse
    </ul>

    {{-- Layar lebar: tabel. Seluruh baris dapat diklik lewat tautan judul yang direntangkan. --}}
    <div class="hidden overflow-hidden rounded-xl border border-zinc-200 bg-white sm:block dark:border-zinc-700 dark:bg-zinc-900">
        @if ($meetings->isEmpty())
            <x-dashboard.empty-state :message="$emptyMessage" :aksi="$aksiKosong" />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    <thead class="bg-zinc-50/80 text-left text-xs font-medium uppercase tracking-wide text-zinc-500 dark:bg-zinc-800/60 dark:text-zinc-400">
                        <tr>
                            <th scope="col" class="py-3 pr-4 pl-5">Nama Acara</th>
                            <th scope="col" class="px-4 py-3">Waktu & Tempat</th>
                            <th scope="col" class="hidden px-4 py-3 lg:table-cell">Pimpinan & Notulis</th>
                            <th scope="col" class="px-4 py-3">Status</th>
                            <th scope="col" class="py-3 pr-5 pl-4"><span class="sr-only">Aksi</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($meetings as $meeting)
                            @php($rekamanMs = (int) ($meeting->recordings_sum_duration_ms ?? 0))
                            <tr wire:key="meeting-{{ $meeting->id }}" class="group relative align-top transition-colors hover:bg-maroon-50/50 dark:hover:bg-white/[0.03]">
                                <td class="max-w-sm py-4 pr-4 pl-5">
                                    <div class="flex gap-3.5">
                                        <x-dashboard.date-tile :date="$meeting->date" />
                                        <div class="min-w-0">
                                            <a href="{{ route('meetings.show', $meeting) }}" class="font-semibold break-words text-zinc-900 after:absolute after:inset-0 group-hover:text-accent-content dark:text-white" wire:navigate>{{ $meeting->title }}</a>
                                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-zinc-500 dark:text-zinc-400">
                                                <span>Dibuat oleh {{ $meeting->creator->name }}</span>
                                                @if ($rekamanMs > 0)
                                                    <span class="inline-flex items-center gap-1 text-xs"><flux:icon.microphone variant="micro" class="size-3.5" />{{ $durasi($rekamanMs) }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="text-zinc-800 dark:text-zinc-200">{{ MeetingTimeFormatter::hariTanggal($meeting->date) }}</div>
                                    <div class="text-zinc-500 dark:text-zinc-400">{{ MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label) }}</div>
                                    @if (filled($meeting->location))
                                        <div class="text-zinc-500 dark:text-zinc-400">{{ $meeting->location }}</div>
                                    @endif
                                </td>
                                <td class="hidden px-4 py-4 lg:table-cell">
                                    @if (filled($meeting->chair_name))
                                        <div class="text-zinc-800 dark:text-zinc-200">{{ $meeting->chair_name }}</div>
                                    @else
                                        <div class="text-zinc-400 italic dark:text-zinc-500">Pimpinan belum diisi</div>
                                    @endif
                                    <div class="text-zinc-500 dark:text-zinc-400">Notulis: {{ $meeting->secretary->name }}</div>
                                </td>
                                <td class="px-4 py-4">
                                    <div class="flex flex-wrap gap-1">
                                        <x-meeting-status-badge :status="$meeting->status" />
                                        @if ($meeting->published_documents_exists && ! $meeting->status->isFinal())
                                            <flux:badge size="sm" color="amber">Revisi</flux:badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-4 pr-5 pl-4">
                                    {{-- z-10: tombol tetap dapat diklik di atas tautan baris. --}}
                                    <div class="relative z-10 flex justify-end gap-1">
                                        <flux:tooltip content="Lihat rapat">
                                            <flux:button size="sm" variant="ghost" icon="eye" icon:variant="outline" class="text-zinc-500 dark:text-zinc-400" :href="route('meetings.show', $meeting)" wire:navigate aria-label="Lihat {{ $meeting->title }}" />
                                        </flux:tooltip>
                                        @can('update', $meeting)
                                            <flux:tooltip content="Ubah data rapat">
                                                <flux:button size="sm" variant="ghost" icon="pencil-square" icon:variant="outline" class="text-zinc-500 dark:text-zinc-400" :href="route('meetings.edit', $meeting)" wire:navigate aria-label="Ubah {{ $meeting->title }}" />
                                            </flux:tooltip>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{ $meetings->links() }}
</section>
