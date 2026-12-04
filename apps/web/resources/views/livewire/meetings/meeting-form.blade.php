<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ $meeting ? 'Ubah Data Rapat' : 'Buat Notula Baru' }}</flux:heading>
        <flux:text>Informasi rapat mengikuti formulir SIGAP Notulensi. Data rapat dapat diubah selama notula belum final.</flux:text>
    </div>

    {{-- novalidate: validasi bawaan peramban berbahasa sesuai peramban ("Please fill in this field"),
         jadi pemeriksaan isian diserahkan ke server yang pesannya berbahasa Indonesia (KNF-23).
         Atribut required tetap dipasang agar pembaca layar mengumumkan isian wajib. --}}
    <div class="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_20rem] 2xl:grid-cols-[minmax(0,1fr)_22rem]">
    <form wire:submit="save" class="min-w-0 space-y-6" novalidate>
        <div class="space-y-6 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex items-center gap-3">
            <span class="flex size-9 items-center justify-center rounded-lg bg-accent/10 text-accent-content"><flux:icon.calendar-days variant="mini" /></span>
            <flux:heading size="lg" level="2">Informasi rapat</flux:heading>
        </div>

        <flux:input wire:model="title" label="Nama Acara / Pembahasan Rapat" badge="Wajib"
            placeholder="Contoh: Rapat Koordinasi Teknis Evaluasi Litbang Sesi 1" required autofocus />

        <div class="grid gap-6 sm:grid-cols-2">
            <flux:input wire:model="date" type="date" label="Hari & Tanggal" badge="Wajib" required />
            <flux:input wire:model.blur="startTime" type="time" label="Waktu mulai" badge="Wajib" required />
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <flux:input wire:model="location" label="Tempat / Ruangan" badge="Wajib"
                placeholder="Contoh: Ruang Rapat BRIDA Kota Makassar" required />

            <flux:input wire:model="timeLabel" label="Keterangan waktu" :placeholder="$defaultTimeLabel"
                :description="'Opsional. Bila kosong, tertulis “'.$defaultTimeLabel.'”.'" />
        </div>

        {{-- Akun dipilih lebih dulu: hanya pimpinan yang ditautkan yang dapat melihat rapat ini (KNF-03). --}}
        <div class="grid items-start gap-6 lg:grid-cols-2">
        <flux:select wire:model.live="chairUserId" label="Akun pimpinan di SINORA"
            description="Pimpinan yang dipilih dapat melihat rapat ini di SINORA. Pilih “Tanpa akun SINORA” bila pimpinan tidak memakai SINORA.">
            <flux:select.option value="">Tanpa akun SINORA</flux:select.option>
            @foreach ($chairOptions as $option)
                <flux:select.option value="{{ $option->id }}">{{ $option->name }}{{ $option->jabatan ? ' ('.$option->jabatan.')' : '' }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model="chairName" label="Pimpinan Rapat" badge="Wajib"
            placeholder="Contoh: Kepala BRIDA Kota Makassar" required
            description="Tertulis di notula seperti di SIGAP. Terisi otomatis dari akun yang dipilih dan dapat diubah." />
        </div>

        {{-- Penanda tangan notula (KF-14): notulis selalu; pimpinan bila dicentang dan punya akun SINORA. --}}
        @if ($this->signersLocked())
            <flux:callout icon="lock-closed" heading="Penanda tangan dikunci">
                <flux:callout.text>Notula rapat ini sedang menunggu tanda tangan, jadi akun pimpinan, notulis, dan tanda tangan pimpinan tidak dapat diubah.</flux:callout.text>
            </flux:callout>
        @else
            <flux:checkbox wire:model="requireChairSignature" label="Pimpinan ikut menandatangani notula"
                description="Notulis selalu menandatangani. Pimpinan hanya dapat menandatangani bila akunnya dipilih di atas." />
        @endif

        @if ($this->choosesSecretary())
            <flux:select wire:model="secretaryUserId" label="Nama Notulis" badge="Wajib" required>
                <flux:select.option value="">Pilih notulis</flux:select.option>
                @foreach ($secretaryOptions as $option)
                    <flux:select.option value="{{ $option->id }}">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>
        @else
            <flux:input label="Nama Notulis" :value="$secretaryName" readonly
                description="Terisi dari akun notulis rapat ini." />
        @endif

        </div>

        <div class="space-y-6 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex items-center gap-3">
            <span class="flex size-9 items-center justify-center rounded-lg bg-accent/10 text-accent-content"><flux:icon.user-group variant="mini" /></span>
            <div>
                <flux:heading size="lg" level="2">Peserta dan agenda</flux:heading>
                <flux:text class="text-sm">Opsional, tetapi membantu AI mengenali pembicara dan membagi topik.</flux:text>
            </div>
        </div>
        <flux:input wire:model="participantsSummary" label="Keterangan Ringkas Peserta"
            placeholder="Contoh: Seluruh Pejabat Struktural dan Tim Fungsional" description="Opsional." />

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <flux:textarea wire:model="participants" label="Daftar peserta" rows="4"
                :description="'Opsional. Satu nama per baris, paling banyak '.\App\Livewire\Meetings\MeetingForm::MAX_PARTICIPANTS.' nama. Membantu AI menyarankan nama pembicara.'" />

            <flux:textarea wire:model="agenda" label="Agenda" rows="4"
                description="Opsional. Satu butir per baris. Bila diisi, AI memakainya sebagai acuan pembagian topik." />
        </div>

        </div>
        <div class="flex flex-wrap items-center gap-3">
            <flux:button variant="primary" type="submit">Simpan</flux:button>
            <flux:button :href="$meeting ? route('meetings.show', $meeting) : route('dashboard')" wire:navigate>Batal</flux:button>
        </div>
    </form>

    {{-- Panel pendamping (layar lebar): apa yang terjadi setelah disimpan. --}}
    <aside class="space-y-4 xl:sticky xl:top-6" aria-label="Panduan">
        <div class="rounded-2xl border border-zinc-200 bg-zinc-50 p-6 dark:border-zinc-700 dark:bg-zinc-800/50">
            <flux:heading size="sm" level="2" class="text-zinc-900 dark:text-white">Setelah disimpan</flux:heading>
            <ol class="mt-4 space-y-4 text-sm">
                @foreach ([
                    ['Rekam atau unggah', 'Rekam langsung dari halaman rapat atau unggah berkas audio, paling lama 4 jam.'],
                    ['Proses dengan AI', 'Rapat 60 menit biasanya selesai sekitar 20 menit. Halaman diperbarui sendiri.'],
                    ['Tinjau draf', 'Setiap paragraf menunjuk bagian transkrip. Konfirmasi bagian yang ditandai.'],
                    ['Tanda tangan dan terbit', 'PDF terbit dengan kode QR, dan teks siap disalin ke SIGAP.'],
                ] as [$judul, $isi])
                    <li class="flex gap-3">
                        <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-accent/10 text-xs font-semibold tabular-nums text-accent-content">{{ $loop->iteration }}</span>
                        <span>
                            <span class="block font-medium text-zinc-900 dark:text-white">{{ $judul }}</span>
                            <span class="mt-0.5 block text-pretty text-zinc-600 dark:text-zinc-400">{{ $isi }}</span>
                        </span>
                    </li>
                @endforeach
            </ol>
        </div>
        <p class="px-1 text-sm text-pretty text-zinc-500 dark:text-zinc-400">
            Isian bertanda <span class="font-medium text-zinc-700 dark:text-zinc-300">Wajib</span> mengikuti formulir SIGAP Notulensi. Daftar peserta dan agenda membantu AI mengenali pembicara dan membagi topik.
        </p>
    </aside>
    </div>
</section>
