@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')

<section class="w-full max-w-4xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-2">
            <x-meeting-status-badge :status="$meeting->status" />
            <flux:heading size="xl" level="1">{{ $meeting->title }}</flux:heading>
            <flux:text>Dibuat oleh {{ $meeting->creator->name }}.</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($meeting->current_minute_id !== null)
                <flux:button variant="primary" icon="document-text" :href="route('meetings.editor', $meeting)" wire:navigate>Buka Editor Notula</flux:button>
                <flux:button icon="users" :href="route('meetings.speakers', $meeting)" wire:navigate>Pembicara</flux:button>
                @if ($meeting->status === App\Enums\MeetingStatus::AwaitingSignature)
                    <flux:button icon="pencil" :href="route('meetings.sign', $meeting)" wire:navigate>Tanda Tangan</flux:button>
                @endif
                @if ($documentUrl)
                    <flux:button variant="primary" icon="arrow-down-tray" :href="$documentUrl">Unduh PDF</flux:button>
                @endif
            @endif
            @can('update', $meeting)
                <flux:button icon="pencil-square" :href="route('meetings.edit', $meeting)" wire:navigate>Ubah Data Rapat</flux:button>
            @endcan
        </div>
    </div>

    @can('update', $meeting)
        @if ($meeting->chair_user_id === null)
            <flux:callout variant="warning" icon="exclamation-triangle" heading="Pimpinan belum ditautkan ke akun SINORA">
                <flux:callout.text>Pimpinan rapat ini belum dapat melihat rapat di SINORA. Bila pimpinan memakai SINORA, pilih akunnya melalui Ubah Data Rapat.</flux:callout.text>
            </flux:callout>
        @endif
    @endcan

    <div class="rounded-lg border border-zinc-200 p-6 dark:border-zinc-700">
        <flux:heading size="lg" level="2">Informasi Rapat</flux:heading>
        <dl class="mt-4 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[12rem_1fr]">
            <dt class="text-zinc-500 dark:text-zinc-400">Hari / Tanggal</dt>
            <dd>{{ MeetingTimeFormatter::hariTanggal($meeting->date) }}</dd>

            <dt class="text-zinc-500 dark:text-zinc-400">Waktu</dt>
            <dd>{{ MeetingTimeFormatter::waktuPelaksanaan($meeting->start_time, $meeting->time_label) }}</dd>

            <dt class="text-zinc-500 dark:text-zinc-400">Tempat</dt>
            <dd>{{ $meeting->location }}</dd>

            <dt class="text-zinc-500 dark:text-zinc-400">Acara / Pembahasan</dt>
            <dd>{{ $meeting->title }}</dd>

            <dt class="text-zinc-500 dark:text-zinc-400">Pimpinan Rapat</dt>
            <dd>
                {{ $meeting->chair_name ?? '-' }}
                @if ($meeting->chair)
                    <span class="text-zinc-500 dark:text-zinc-400">(akun SINORA: {{ $meeting->chair->name }})</span>
                @endif
            </dd>

            <dt class="text-zinc-500 dark:text-zinc-400">Peserta Rapat</dt>
            <dd>{{ $meeting->participants_summary ?? '-' }}</dd>

            <dt class="text-zinc-500 dark:text-zinc-400">Notulis</dt>
            <dd>{{ $meeting->secretary->name }}</dd>
        </dl>
    </div>

    <livewire:meetings.recording-panel :meeting="$meeting" />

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
</section>
