@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

<section class="w-full space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <flux:heading size="xl" level="1" class="break-words text-balance">{{ $meeting->title }}</flux:heading>
                <x-meeting-status-badge :status="$meeting->status" />
            </div>
            <flux:text>Dibuat oleh {{ $meeting->creator->name }}.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($meeting->current_minute_id !== null)
                {{-- Satu tombol utama: unduh PDF bila sudah terbit, selain itu buka editor. --}}
                <flux:button :variant="$documentUrl ? 'filled' : 'primary'" icon="document-text" :href="route('meetings.editor', $meeting)" wire:navigate>Buka Editor Notula</flux:button>
                <flux:button icon="users" :href="route('meetings.speakers', $meeting)" wire:navigate>Pembicara</flux:button>
                @if ($meeting->status === App\Enums\MeetingStatus::AwaitingSignature)
                    <flux:button icon="pencil" :href="route('meetings.sign', $meeting)" wire:navigate>Tanda Tangan</flux:button>
                @endif
                @if ($documentUrl)
                    <flux:button variant="primary" icon="arrow-down-tray" :href="$documentUrl">Unduh PDF</flux:button>
                @endif
            @endif
            @can('revise', $meeting)
                <flux:modal.trigger name="buat-revisi">
                    <flux:button icon="document-duplicate">Buat Versi Revisi</flux:button>
                </flux:modal.trigger>
            @endcan
            @can('update', $meeting)
                <flux:button icon="pencil-square" :href="route('meetings.edit', $meeting)" wire:navigate>Ubah Data Rapat</flux:button>
            @endcan
        </div>
    </div>

    @if ($revision)
        <flux:callout variant="warning" icon="document-duplicate" :heading="'Revisi dari notula final '.$revision['document_no']">
            <flux:callout.text>{{ $revision['note'] }}</flux:callout.text>
            <flux:callout.text class="mt-1 text-xs">Dibuat oleh {{ $revision['by'] }}, {{ MeetingTimeFormatter::stempel($revision['at']) }}. Dokumen {{ $revision['document_no'] }} tetap berlaku sampai versi revisi ditandatangani dan terbit.</flux:callout.text>
        </flux:callout>
    @endif

    @can('revise', $meeting)
        <flux:modal name="buat-revisi" class="md:w-lg">
            <form wire:submit="buatRevisi" novalidate class="space-y-5">
                <div class="space-y-2">
                    <flux:heading size="lg">Buat versi revisi</flux:heading>
                    <flux:text>Notula final {{ $document?->document_no }} tidak diubah. Isinya disalin ke versi baru untuk disunting, lalu ditandatangani ulang oleh semua penanda tangan dan diterbitkan dengan nomor dokumen baru. Dokumen lama tetap tersimpan.</flux:text>
                </div>
                <flux:textarea wire:model="alasanRevisi" label="Alasan revisi" badge="Wajib" required rows="3"
                    description="Contoh: salah ketik nama peserta pada paragraf 3." />
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button">Batal</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit">Buat versi revisi</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan

    @can('update', $meeting)
        @if (($belum = $meeting->missingDetails()) !== [])
            <flux:callout variant="warning" icon="pencil-square" heading="Data rapat belum lengkap" data-test="data-belum-lengkap">
                <flux:callout.text>{{ ucfirst(implode(' dan ', $belum)) }} belum diisi. Rekaman dan pemrosesan tetap berjalan; lengkapi sebelum notula diajukan untuk tanda tangan.</flux:callout.text>
                <div class="mt-3">
                    {{-- Modal di halaman ini, bukan formulir di halaman lain: pindah halaman menghentikan perekaman. --}}
                    <flux:modal.trigger name="lengkapi-data">
                        <flux:button size="sm" icon="pencil-square" data-test="buka-lengkapi-data">Lengkapi data rapat</flux:button>
                    </flux:modal.trigger>
                </div>
            </flux:callout>
        @elseif ($meeting->chair_user_id === null)
            <flux:callout variant="warning" icon="exclamation-triangle" heading="Pimpinan belum ditautkan ke akun SINORA">
                <flux:callout.text>Pimpinan rapat ini belum dapat melihat rapat di SINORA. Bila pimpinan memakai SINORA, pilih akunnya melalui Ubah Data Rapat.</flux:callout.text>
            </flux:callout>
        @endif

        {{-- Lengkapi data rapat (Rekam Sekarang): hanya isian yang wajib sebelum tanda tangan. --}}
        <flux:modal name="lengkapi-data" class="md:w-lg">
            <form wire:submit="simpanDataRapat" novalidate class="space-y-5" data-test="form-lengkapi-data">
                <div class="space-y-2">
                    <flux:heading size="lg">Lengkapi data rapat</flux:heading>
                    <flux:text>Bila rapat sedang direkam, perekaman tetap berjalan selama formulir ini diisi. Data lain dapat diubah lewat Ubah Data Rapat setelah perekaman selesai.</flux:text>
                </div>
                <flux:input wire:model="tempat" label="Tempat / Ruangan" badge="Wajib" required
                    placeholder="Contoh: Ruang Rapat BRIDA Kota Makassar" />
                <flux:select wire:model.live="akunPimpinan" label="Akun pimpinan di SINORA"
                    description="Pilih “Tanpa akun SINORA” bila pimpinan tidak memakai SINORA.">
                    <flux:select.option value="">Tanpa akun SINORA</flux:select.option>
                    @foreach ($chairOptions as $option)
                        <flux:select.option value="{{ $option->id }}">{{ $option->name }}{{ $option->jabatan ? ' ('.$option->jabatan.')' : '' }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="pimpinan" label="Pimpinan Rapat" badge="Wajib" required
                    placeholder="Contoh: Kepala BRIDA Kota Makassar"
                    description="Tertulis di notula seperti di SIGAP. Terisi otomatis dari akun yang dipilih dan dapat diubah." />
                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button">Batal</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit">Simpan</flux:button>
                </div>
            </form>
        </flux:modal>
    @endcan

    {{-- Layar lebar: isi kerja di kolom utama, informasi rapat di kolom samping. --}}
    <div class="grid gap-6 lg:grid-cols-[minmax(0,1fr)_22rem] xl:grid-cols-[minmax(0,1fr)_24rem]">
        <div class="min-w-0 space-y-6">
            @if ($documents->isNotEmpty())
                <div class="rounded-lg border border-zinc-200 p-6 dark:border-zinc-700" data-test="dokumen-terbit">
                    <flux:heading size="lg" level="2">Dokumen terbit</flux:heading>
                    <ul class="mt-3 divide-y divide-zinc-200 border-t border-zinc-200 text-sm dark:divide-zinc-700 dark:border-zinc-700">
                        @foreach ($documents as $doc)
                            <li wire:key="dokumen-{{ $doc->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                                <div class="min-w-0">
                                    <div class="font-medium">{{ $doc->document_no }} (versi {{ $doc->minute->version }})</div>
                                    <div class="text-zinc-500 dark:text-zinc-400">Terbit {{ MeetingTimeFormatter::stempel($doc->published_at) }}</div>
                                </div>
                                <div class="flex items-center gap-3">
                                    @if ($loop->first)
                                        <flux:badge size="sm" color="green">{{ $revision ? 'Berlaku, sedang direvisi' : 'Berlaku' }}</flux:badge>
                                    @else
                                        <flux:badge size="sm" color="zinc">Digantikan {{ $documents[$loop->index - 1]->document_no }}</flux:badge>
                                    @endif
                                    <flux:button size="sm" variant="ghost" icon="arrow-down-tray" :href="$documentUrls[$doc->id]">Unduh</flux:button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <livewire:meetings.recording-panel :meeting="$meeting" />
        </div>
        <aside class="space-y-6 lg:sticky lg:top-6 lg:self-start">
            <div class="rounded-lg border border-zinc-200 p-6 dark:border-zinc-700">
                <flux:heading size="lg" level="2">Informasi Rapat</flux:heading>
                <dl class="mt-4 grid gap-y-3 text-sm sm:grid-cols-[10rem_1fr] sm:gap-x-4 lg:grid-cols-1 lg:gap-y-1">
                    <dt class="text-zinc-500 lg:mt-2 dark:text-zinc-400">Hari / Tanggal</dt>
                    <dd>{{ MeetingTimeFormatter::hariTanggal($meeting->date) }}</dd>

                    <dt class="text-zinc-500 lg:mt-2 dark:text-zinc-400">Waktu</dt>
                    <dd>{{ MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label) }}</dd>

                    <dt class="text-zinc-500 lg:mt-2 dark:text-zinc-400">Tempat</dt>
                    <dd>
                        @if (filled($meeting->location))
                            {{ $meeting->location }}
                        @else
                            <span class="text-amber-700 dark:text-amber-400">Belum diisi</span>
                        @endif
                    </dd>

                    <dt class="text-zinc-500 lg:mt-2 dark:text-zinc-400">Acara / Pembahasan</dt>
                    <dd>{{ $meeting->title }}</dd>

                    <dt class="text-zinc-500 lg:mt-2 dark:text-zinc-400">Pimpinan Rapat</dt>
                    <dd>
                        @if (filled($meeting->chair_name))
                            {{ $meeting->chair_name }}
                        @else
                            <span class="text-amber-700 dark:text-amber-400">Belum diisi</span>
                        @endif
                        @if ($meeting->chair)
                            <span class="text-zinc-500 dark:text-zinc-400">(akun SINORA: {{ $meeting->chair->name }})</span>
                        @endif
                    </dd>

                    <dt class="text-zinc-500 lg:mt-2 dark:text-zinc-400">Peserta Rapat</dt>
                    <dd>{{ $meeting->participants_summary ?? '-' }}</dd>

                    <dt class="text-zinc-500 lg:mt-2 dark:text-zinc-400">Notulis</dt>
                    <dd>{{ $meeting->secretary->name }}</dd>
                </dl>
            </div>

            @if ($meeting->agenda)
                <div class="rounded-lg border border-zinc-200 p-6 dark:border-zinc-700">
                    <flux:heading size="lg" level="2">Agenda</flux:heading>
                    <p class="mt-3 whitespace-pre-line text-sm">{{ $meeting->agenda }}</p>
                </div>
            @endif

            @if ($meeting->participants)
                <div class="rounded-lg border border-zinc-200 p-6 dark:border-zinc-700">
                    <flux:heading size="lg" level="2">Daftar peserta</flux:heading>
                    <ul class="mt-3 list-disc space-y-1 ps-5 text-sm">
                        @foreach ($meeting->participants as $name)
                            <li>{{ $name }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </aside>
    </div>
</section>
