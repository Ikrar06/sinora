@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

<section class="w-full max-w-3xl space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">Pemberitahuan</flux:heading>
            <flux:text>Hasil pemrosesan AI untuk rapat yang Anda catat atau buat.</flux:text>
        </div>
        @if ($unread > 0)
            <flux:button size="sm" icon="check" wire:click="markAllRead">Tandai semua dibaca</flux:button>
        @endif
    </div>

    <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" data-test="daftar-pemberitahuan">
        @forelse ($notifications as $notification)
            <li wire:key="pemberitahuan-{{ $notification->id }}">
                <button type="button" wire:click="open('{{ $notification->id }}')"
                    @class([
                        'flex w-full items-start gap-3 px-4 py-3.5 text-start hover:bg-zinc-50 dark:hover:bg-zinc-800/60',
                        'bg-accent/5' => $notification->read_at === null,
                    ])>
                    @if ($notification->data['succeeded'] ?? false)
                        <flux:icon.check-circle variant="mini" class="mt-0.5 size-5 shrink-0 text-green-700 dark:text-green-400" />
                    @else
                        <flux:icon.exclamation-triangle variant="mini" class="mt-0.5 size-5 shrink-0 text-red-700 dark:text-red-400" />
                    @endif
                    <span class="min-w-0 flex-1 space-y-0.5">
                        <span class="block font-medium break-words">{{ $notification->data['meeting_title'] ?? 'Rapat' }}</span>
                        <span class="block text-sm text-zinc-600 dark:text-zinc-300">{{ $notification->data['message'] ?? '' }}</span>
                        <span class="block text-xs text-zinc-500 dark:text-zinc-400">{{ MeetingTimeFormatter::stempel($notification->created_at) }}</span>
                    </span>
                    @if ($notification->read_at === null)
                        <span class="mt-1.5 size-2 shrink-0 rounded-full bg-accent" aria-label="Belum dibaca"></span>
                    @endif
                </button>
            </li>
        @empty
            <li class="px-4 py-10 text-center text-sm text-zinc-500 dark:text-zinc-400">Belum ada pemberitahuan.</li>
        @endforelse
    </ul>

    {{ $notifications->links() }}
</section>
