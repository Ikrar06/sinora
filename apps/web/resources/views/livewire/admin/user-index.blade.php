<section class="w-full space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Kelola Pengguna</flux:heading>
            <flux:text>Tambah, ubah, dan nonaktifkan akun. Akun tidak dihapus agar riwayat notula tetap utuh.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" :href="route('admin.users.create')" wire:navigate>Tambah Pengguna</flux:button>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" label="Cari" placeholder="Nama, email, atau NIP" icon="magnifying-glass" />
        <flux:select wire:model.live="role" label="Peran">
            <flux:select.option value="">Semua peran</flux:select.option>
            @foreach ($roles as $item)
                <flux:select.option value="{{ $item->value }}">{{ $item->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status" label="Status">
            <flux:select.option value="">Semua status</flux:select.option>
            <flux:select.option value="aktif">Aktif</flux:select.option>
            <flux:select.option value="nonaktif">Nonaktif</flux:select.option>
        </flux:select>
    </div>

    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                <tr>
                    <th class="px-4 py-3 font-medium">Nama</th>
                    <th class="px-4 py-3 font-medium">Email</th>
                    <th class="px-4 py-3 font-medium">NIP / Jabatan</th>
                    <th class="px-4 py-3 font-medium">Peran</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($users as $user)
                    <tr wire:key="user-{{ $user->id }}">
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-3">
                                <flux:avatar size="sm" :name="$user->name" :initials="$user->initials()" />
                                <span class="font-medium">{{ $user->name }}</span>
                            </div>
                        </td>
                        <td class="px-4 py-3">{{ $user->email }}</td>
                        <td class="px-4 py-3">
                            <div>{{ $user->nip ?? '-' }}</div>
                            <div class="text-zinc-500">{{ $user->jabatan ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $user->role->label() }}</td>
                        <td class="px-4 py-3">
                            @if ($user->is_active)
                                <flux:badge size="sm" color="emerald">Aktif</flux:badge>
                            @else
                                <flux:badge size="sm" color="zinc">Nonaktif</flux:badge>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-2">
                                <flux:button size="sm" :href="route('admin.users.edit', $user)" wire:navigate>Ubah</flux:button>
                                @unless ($user->is(auth()->user()))
                                    <flux:button size="sm" variant="ghost" :icon="$user->is_active ? 'no-symbol' : 'arrow-path'"
                                        @class(['text-red-700! dark:text-red-400!' => $user->is_active])
                                        wire:click="toggleActive({{ $user->id }})"
                                        wire:confirm="{{ $user->is_active ? 'Nonaktifkan akun '.$user->name.'? Pengguna tidak dapat masuk sampai diaktifkan kembali.' : 'Aktifkan kembali akun '.$user->name.'?' }}">
                                        {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </flux:button>
                                @endunless
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-zinc-500">Tidak ada pengguna yang cocok.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $users->links() }}
</section>
