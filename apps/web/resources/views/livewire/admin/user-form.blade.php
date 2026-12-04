<section class="w-full space-y-6">
    <div>
        <flux:heading size="xl" level="1">{{ $user ? 'Ubah Pengguna' : 'Tambah Pengguna' }}</flux:heading>
        <flux:text>
            {{ $user
                ? 'Perbarui data akun. Nonaktifkan akun dari halaman daftar pengguna.'
                : 'Akun baru menerima tautan aktivasi lewat email untuk mengatur kata sandinya sendiri.' }}
        </flux:text>
    </div>

    <div class="grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_20rem] 2xl:grid-cols-[minmax(0,1fr)_22rem]">
    <form wire:submit="save" class="min-w-0 space-y-6 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm sm:p-8 dark:border-zinc-700 dark:bg-zinc-900">
        <flux:input wire:model="name" label="Nama lengkap" required autofocus />
        <flux:input wire:model="email" label="Email" type="email" required autocomplete="off" spellcheck="false" />

        <div class="grid gap-6 sm:grid-cols-2">
            <flux:input wire:model="nip" label="NIP" description="Opsional" inputmode="numeric" spellcheck="false" />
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

    <aside class="rounded-2xl border border-zinc-200 bg-zinc-50 p-6 xl:sticky xl:top-6 dark:border-zinc-700 dark:bg-zinc-800/50" aria-label="Hak peran">
        <flux:heading size="sm" level="2" class="text-zinc-900 dark:text-white">Hak setiap peran</flux:heading>
        <dl class="mt-4 space-y-4 text-sm">
            <div>
                <dt class="font-medium text-zinc-900 dark:text-white">Notulis</dt>
                <dd class="mt-0.5 text-pretty text-zinc-600 dark:text-zinc-400">Membuat rapat, merekam atau mengunggah rekaman, menyunting draf, dan menandatangani sebagai notulis.</dd>
            </div>
            <div>
                <dt class="font-medium text-zinc-900 dark:text-white">Pimpinan Rapat</dt>
                <dd class="mt-0.5 text-pretty text-zinc-600 dark:text-zinc-400">Melihat rapat yang dipimpinnya dan menandatangani notula bila diminta.</dd>
            </div>
            <div>
                <dt class="font-medium text-zinc-900 dark:text-white">Administrator</dt>
                <dd class="mt-0.5 text-pretty text-zinc-600 dark:text-zinc-400">Mengelola pengguna, pengaturan instansi, glosarium, dan token API, serta melihat semua rapat.</dd>
            </div>
        </dl>
    </aside>
    </div>
</section>
