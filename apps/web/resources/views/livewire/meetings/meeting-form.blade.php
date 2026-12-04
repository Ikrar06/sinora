<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ $meeting ? 'Ubah Data Rapat' : 'Buat Notula Baru' }}</flux:heading>
        <flux:text>Informasi rapat mengikuti formulir SIGAP Notulensi. Data rapat dapat diubah selama notula belum final.</flux:text>
    </div>

    {{-- novalidate: validasi bawaan peramban berbahasa sesuai peramban ("Please fill in this field"),
         jadi pemeriksaan isian diserahkan ke server yang pesannya berbahasa Indonesia (KNF-23).
         Atribut required tetap dipasang agar pembaca layar mengumumkan isian wajib. --}}
    <form wire:submit="save" class="space-y-6" novalidate>
        <div class="space-y-6 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-900">
        <div class="flex items-center gap-3">
            <span class="flex size-9 items-center justify-center rounded-lg bg-accent/10 text-accent-content"><flux:icon.calendar-days variant="mini" /></span>
            <flux:heading size="lg" level="2">A. Informasi Rapat</flux:heading>
        </div>

        <flux:input wire:model="title" label="Nama Acara / Pembahasan Rapat" badge="Wajib"
            placeholder="Contoh: Rapat Koordinasi Teknis Evaluasi Litbang Sesi 1" required autofocus />

        <div class="grid gap-6 sm:grid-cols-2">
            <flux:input wire:model="date" type="date" label="Hari & Tanggal" badge="Wajib" required />
            <flux:input wire:model.blur="startTime" type="time" label="Waktu mulai" badge="Wajib" required />
        </div>

        <flux:input wire:model="timeLabel" label="Keterangan waktu" :placeholder="$defaultTimeLabel"
            :description="'Opsional. Bila kosong, tertulis “'.$defaultTimeLabel.'”.'" />

        <flux:input wire:model="location" label="Tempat / Ruangan" badge="Wajib"
            placeholder="Contoh: Ruang Rapat BRIDA Kota Makassar" required />

        {{-- Akun dipilih lebih dulu: hanya pimpinan yang ditautkan yang dapat melihat rapat ini (KNF-03). --}}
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

        <flux:input wire:model="participantsSummary" label="Keterangan Ringkas Peserta"
            placeholder="Contoh: Seluruh Pejabat Struktural dan Tim Fungsional" description="Opsional." />

        <flux:textarea wire:model="participants" label="Daftar peserta" rows="4"
            :description="'Opsional. Satu nama per baris, paling banyak '.\App\Livewire\Meetings\MeetingForm::MAX_PARTICIPANTS.' nama. Membantu AI menyarankan nama pembicara.'" />

        <flux:textarea wire:model="agenda" label="Agenda" rows="4"
            description="Opsional. Satu butir per baris. Bila diisi, AI memakainya sebagai acuan pembagian topik." />

        </div>
        <div class="flex flex-wrap items-center gap-3">
            <flux:button variant="primary" type="submit">Simpan</flux:button>
            <flux:button :href="$meeting ? route('meetings.show', $meeting) : route('dashboard')" wire:navigate>Batal</flux:button>
        </div>
    </form>
</section>
