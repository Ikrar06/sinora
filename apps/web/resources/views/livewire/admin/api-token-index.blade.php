<section class="w-full space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="max-w-[70ch] space-y-1">
            <flux:heading size="xl" level="1">Token API</flux:heading>
            <flux:text>Token untuk sistem lain (misalnya SIGAP) yang mengambil rapat, notula, dan PDF bertanda tangan lewat API. Setiap token boleh membaca (<code>{{ \App\Livewire\Admin\ApiTokenIndex::ABILITY }}</code>); membuat rapat hanya bila dicentang.</flux:text>
        </div>
        <flux:button icon="book-open" :href="route('admin.api-tokens.docs')" wire:navigate data-test="buka-dokumentasi-api">Dokumentasi API</flux:button>
    </div>

    @if ($plainToken)
        <div class="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-700 dark:bg-amber-950" role="alert">
            <flux:heading size="lg" level="2">Salin token sekarang</flux:heading>
            <flux:text>Token ini hanya ditampilkan sekali. Simpan di tempat aman; jika hilang, cabut lalu buat token baru.</flux:text>
            <flux:input :value="$plainToken" readonly copyable aria-label="Token API baru" />
            <flux:button size="sm" wire:click="dismissToken">Sudah saya salin</flux:button>
        </div>
    @endif

    <form wire:submit="create" class="max-w-xl space-y-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading size="lg" level="2">Buat token</flux:heading>
        <flux:input wire:model="name" label="Nama token" placeholder="Contoh: SIGAP Brida" required />
        <flux:select wire:model="expiresInDays" label="Masa berlaku">
            <flux:select.option value="30">30 hari</flux:select.option>
            <flux:select.option value="90">90 hari</flux:select.option>
            <flux:select.option value="365">1 tahun</flux:select.option>
            <flux:select.option value="">Tanpa batas</flux:select.option>
        </flux:select>
        <flux:checkbox wire:model="canCreateMeetings" label="Boleh membuat dan mengubah rapat"
            description="Sistem pemanggil dapat membuat rapat berstatus Dijadwalkan dari undangan SIGAP, lalu mengubah atau menghapusnya selama belum direkam. Perekaman, tinjauan, dan tanda tangan tetap di SINORA." />
        <flux:button variant="primary" type="submit">Buat token</flux:button>
    </form>

    <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
        <table class="min-w-full divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
            <thead class="bg-zinc-50 text-left text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                <tr>
                    <th class="px-4 py-3 font-medium">Nama</th>
                    <th class="px-4 py-3 font-medium">Kemampuan</th>
                    <th class="px-4 py-3 font-medium">Dibuat oleh</th>
                    <th class="px-4 py-3 font-medium">Dibuat</th>
                    <th class="px-4 py-3 font-medium">Terakhir dipakai</th>
                    <th class="px-4 py-3 font-medium">Berlaku sampai</th>
                    <th class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($tokens as $token)
                    <tr wire:key="token-{{ $token->id }}">
                        <td class="px-4 py-3 font-medium">{{ $token->name }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                <flux:badge size="sm" color="zinc">Baca</flux:badge>
                                @if ($token->can(\App\Livewire\Admin\ApiTokenIndex::WRITE_ABILITY))
                                    <flux:badge size="sm" color="amber">Buat dan ubah rapat</flux:badge>
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            {{ $token->tokenable?->name ?? '-' }}
                            @if ($token->tokenable instanceof \App\Models\User && ! $token->tokenable->is_active)
                                <flux:badge size="sm" color="red" class="ms-1">Akun nonaktif</flux:badge>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $token->created_at?->translatedFormat('j M Y H:i') }}</td>
                        <td class="px-4 py-3">{{ $token->last_used_at?->translatedFormat('j M Y H:i') ?? 'Belum pernah' }}</td>
                        <td class="px-4 py-3">
                            @if ($token->expires_at === null)
                                Tanpa batas
                            @elseif ($token->expires_at->isPast())
                                <flux:badge size="sm" color="red">Kedaluwarsa</flux:badge>
                            @else
                                {{ $token->expires_at->translatedFormat('j M Y') }}
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end">
                                <flux:button size="sm" variant="ghost" class="text-red-700! dark:text-red-400!" wire:click="revoke({{ $token->id }})" wire:confirm="Cabut token {{ $token->name }}? Sistem yang memakainya tidak dapat mengakses API lagi.">Cabut</flux:button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-zinc-500">Belum ada token API.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $tokens->links() }}
</section>
