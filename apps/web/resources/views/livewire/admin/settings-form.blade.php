<section class="w-full max-w-6xl space-y-8">
    <div>
        <flux:heading size="xl" level="1">Pengaturan Aplikasi</flux:heading>
        <flux:text>Identitas instansi dan kop dipakai di PDF notula. Penanda tangan bawaan dan masa simpan audio berlaku untuk rapat baru.</flux:text>
    </div>

    <form wire:submit="save" class="divide-y divide-zinc-200 border-t border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        {{-- Pola halaman pengaturan: judul dan penjelasan di kiri, isian di kanan. --}}
        <div class="grid gap-6 py-8 lg:grid-cols-[18rem_minmax(0,1fr)] lg:gap-12">
            <div class="space-y-1">
                <flux:heading size="lg" level="2">Identitas instansi</flux:heading>
                <flux:text>Nama, alamat, baris kop, dan logo yang tercetak di kepala PDF notula.</flux:text>
            </div>
            <div class="max-w-2xl space-y-6">
            <flux:input wire:model="nama" label="Nama instansi" required />
            <flux:textarea wire:model="alamat" label="Alamat, email, dan situs" description="Ditampilkan di bawah baris kop PDF." rows="2" />
            <flux:textarea wire:model="kopBaris" label="Baris kop" description="Satu baris per baris kop, dari atas ke bawah." rows="3" required />

            <div class="grid gap-6 sm:grid-cols-2">
                @foreach (['kiri' => ['logoKiri', 'instansi.logo_kiri_path', 'Logo kiri (pemerintah kota)'], 'kanan' => ['logoKanan', 'instansi.logo_kanan_path', 'Logo kanan (instansi)']] as $side => [$field, $key, $label])
                    <div class="space-y-2">
                        <x-file-picker wire:model="{{ $field }}" :label="$label" description="PNG atau JPEG, paling besar 1 MB." accept="image/png,image/jpeg" />
                        @if ($preview = $this->logoPreview($key))
                            <div class="flex items-center gap-3">
                                <img src="{{ $preview }}" alt="{{ $label }}" height="64" class="h-16 w-auto rounded border border-zinc-200 bg-white p-1 dark:border-zinc-700">
                                <flux:button size="sm" variant="ghost" type="button" wire:click="removeLogo('{{ $side }}')" wire:confirm="Hapus {{ strtolower($label) }}?">Hapus logo</flux:button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
            </div>
        </div>

        <div class="grid gap-6 py-8 lg:grid-cols-[18rem_minmax(0,1fr)] lg:gap-12">
            <div class="space-y-1">
                <flux:heading size="lg" level="2">Penanda tangan bawaan</flux:heading>
                <flux:text>Notulis selalu menandatangani notula. Pimpinan rapat dapat ditambahkan sebagai penanda tangan bawaan untuk rapat baru.</flux:text>
            </div>
            <div class="max-w-2xl">
                <flux:checkbox wire:model="pimpinanBawaan" label="Sertakan pimpinan rapat sebagai penanda tangan bawaan" />
            </div>
        </div>

        <div class="grid gap-6 py-8 lg:grid-cols-[18rem_minmax(0,1fr)] lg:gap-12">
            <div class="space-y-1">
                <flux:heading size="lg" level="2">Masa simpan rekaman audio</flux:heading>
                <flux:text>Audio dihapus dari layanan AI setelah masa simpan habis. Transkrip dan PDF tetap disimpan.</flux:text>
            </div>
            <div class="max-w-xs">
                <flux:input wire:model="retensiAudioHari" type="number" min="1" max="3650" label="Hapus audio setelah (hari)"
                    description="Dihitung sejak notula berstatus final. Kosongkan agar tidak dihapus otomatis." />
            </div>
        </div>

        <div class="flex justify-end pt-6">
            <flux:button variant="primary" type="submit">Simpan pengaturan</flux:button>
        </div>
    </form>
</section>
