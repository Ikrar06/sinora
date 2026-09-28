<section class="w-full max-w-2xl space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ $user ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</flux:heading>
        <flux:text>
            {{ $user
                ? 'Perbarui data akun. Nonaktifkan akun dari halaman daftar pengguna.'
                : 'Akun baru menerima tautan aktivasi lewat email untuk mengatur kata sandinya sendiri.' }}
        </flux:text>
    </div>

    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="name" label="Nama lengkap" required autofocus />
        <flux:input wire:model="email" label="Email" type="email" required />

        <div class="grid gap-6 sm:grid-cols-2">
            <flux:input wire:model="nip" label="NIP" description="Opsional" />
            <flux:input wire:model="jabatan" label="Jabatan" description="Opsional" />
        </div>

        <flux:select wire:model="role" label="Peran" :disabled="$this->isEditingSelf()">
            @foreach ($roles as $item)
                <flux:select.option value="{{ $item->value }}">{{ $item->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        @if ($this->isEditingSelf())
            <flux:text class="text-sm">Peran akun sendiri tidak dapat diubah.</flux:text>
        @endif

        <div class="flex flex-wrap items-center gap-3">
            <flux:button variant="primary" type="submit">Simpan</flux:button>
            <flux:button :href="route('admin.users.index')" wire:navigate>Batal</flux:button>
            @if ($user)
                <flux:button variant="ghost" wire:click="resendActivationLink" type="button">Kirim ulang tautan aktivasi</flux:button>
            @endif
        </div>
    </form>
</section>
