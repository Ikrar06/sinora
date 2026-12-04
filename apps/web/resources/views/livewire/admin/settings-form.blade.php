<section class="w-full max-w-3xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">Pengaturan Aplikasi</flux:heading>
        <flux:text>Identitas instansi dan kop dipakai di PDF notula. Penanda tangan bawaan dan masa simpan audio berlaku untuk rapat baru.</flux:text>
    </div>

    <form wire:submit="save" class="space-y-8">
        <div class="space-y-6">
            <flux:heading size="lg" level="2">Identitas instansi</flux:heading>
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

        <div class="space-y-4">
            <flux:heading size="lg" level="2">Penanda tangan bawaan</flux:heading>
            <flux:text>Notulis selalu menandatangani notula. Pimpinan rapat dapat ditambahkan sebagai penanda tangan bawaan.</flux:text>
            <flux:checkbox wire:model="pimpinanBawaan" label="Sertakan pimpinan rapat sebagai penanda tangan bawaan" />
        </div>

        <div class="space-y-4">
            <flux:heading size="lg" level="2">Masa simpan rekaman audio</flux:heading>
            <flux:input wire:model="retensiAudioHari" type="number" min="1" max="3650" label="Hapus audio setelah (hari)"
                description="Dihitung sejak notula berstatus final. Kosongkan agar audio tidak dihapus otomatis. Transkrip dan PDF tetap disimpan." />
        </div>

        <flux:button variant="primary" type="submit">Simpan pengaturan</flux:button>
    </form>
</section>
