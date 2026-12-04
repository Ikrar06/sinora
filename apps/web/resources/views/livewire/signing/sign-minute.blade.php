@use('App\Domain\Notulensi\Formatters\MeetingTimeFormatter')
@use('App\Enums\SignerRole')

<section class="w-full max-w-4xl space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="space-y-1">
            <flux:heading size="xl" level="1">Tanda Tangan Notula</flux:heading>
            <flux:text>
                {{ $meeting->title }} · {{ MeetingTimeFormatter::hariTanggal($meeting->date) }}
                @if ($awaiting)
                    · Versi {{ $minute->version }}
                @endif
            </flux:text>
        </div>
        <flux:button icon="arrow-left" :href="route('meetings.show', $meeting)" wire:navigate>Kembali ke rapat</flux:button>
    </div>

    @if ($document)
        <flux:callout variant="success" icon="check-badge" heading="Notula final telah terbit">
            <flux:callout.text>Nomor dokumen {{ $document->document_no }}, versi {{ $minute->version }}, terbit {{ MeetingTimeFormatter::stempel($document->published_at) }}. Notula final tidak dapat diubah.</flux:callout.text>
        </flux:callout>
        <flux:button variant="primary" icon="arrow-down-tray" :href="$documentUrl">Unduh PDF</flux:button>
    @elseif (! $awaiting)
        <flux:callout icon="information-circle" heading="Notula belum diajukan untuk tanda tangan">
            <flux:callout.text>Notulis mengajukan notula dari editor setelah semua bagian bertanda dikonfirmasi.</flux:callout.text>
        </flux:callout>
        @if ($minute)
            <flux:button size="sm" :href="route('meetings.editor', $meeting)" wire:navigate>Buka editor</flux:button>
        @endif
    @else
        @if ($complete && $publishFailure)
            <flux:callout variant="danger" icon="exclamation-triangle" heading="Penerbitan PDF gagal">
                <flux:callout.text>{{ $publishFailure }}</flux:callout.text>
                @if ($canRepublish)
                    <div class="mt-3">
                        <flux:button size="sm" variant="primary" wire:click="republish">Terbitkan ulang</flux:button>
                    </div>
                @endif
            </flux:callout>
        @elseif ($complete)
            {{-- PDF diterbitkan job antrean; halaman diperbarui sampai notula final. --}}
            <div wire:poll.5s>
                <flux:callout variant="success" icon="check-circle" heading="Tanda tangan lengkap">
                    <flux:callout.text>Semua penanda tangan sudah menandatangani versi {{ $minute->version }}. PDF notula sedang diterbitkan, biasanya kurang dari 1 menit. Halaman ini diperbarui otomatis.</flux:callout.text>
                </flux:callout>
            </div>
        @endif

        {{-- Penanda tangan (UC-08): notulis wajib, pimpinan bila diwajibkan untuk rapat ini. --}}
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($signers as $penanda)
                <div wire:key="slot-{{ $penanda['role']->value }}" data-test="slot-{{ $penanda['role']->value }}"
                    class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                    <flux:text class="text-sm">{{ $penanda['role']->documentLabel() }}</flux:text>
                    <flux:heading size="lg" level="2">{{ $penanda['signer']?->name ?? 'Belum ditautkan ke akun' }}</flux:heading>
                    @if ($penanda['signer']?->jabatan)
                        <flux:text class="text-sm">{{ $penanda['signer']->jabatan }}</flux:text>
                    @endif

                    @if ($penanda['signature'])
                        <div class="mt-3 rounded-md border border-zinc-200 bg-white p-2 dark:border-zinc-600">
                            <img src="{{ $penanda['imageUrl'] }}" alt="Tanda tangan {{ $penanda['signer']?->name }}" class="mx-auto h-24 object-contain">
                        </div>
                        <flux:text class="mt-2 text-sm">Ditandatangani {{ MeetingTimeFormatter::stempel($penanda['signature']->signed_at) }}</flux:text>
                    @else
                        <flux:text class="mt-3 text-sm">Belum menandatangani.</flux:text>
                        @if ($penanda['canOpen'] && $openRole !== $penanda['role'])
                            <flux:button size="sm" variant="primary" icon="pencil" class="mt-3" wire:click="open('{{ $penanda['role']->value }}')">
                                {{ $penanda['role'] === SignerRole::Pimpinan && ! $meeting->chair?->is(auth()->user()) ? 'Pimpinan menandatangani di perangkat ini' : 'Tanda tangani' }}
                            </flux:button>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>

        @if ($openRole && $openSigner)
            <div class="space-y-4 rounded-lg border border-sky-300 p-4 dark:border-sky-700" data-test="panel-tanda-tangan">
                <flux:heading size="lg" level="2">Tanda tangan {{ $openRole->label() }}: {{ $openSigner->name }}</flux:heading>

                @if ($needsChairPassword)
                    {{-- Pimpinan di perangkat notulis: kata sandi akun pimpinan sebelum kanvas aktif (A6.7). --}}
                    <form wire:submit="verifyChair" novalidate class="space-y-3">
                        <flux:text>Serahkan perangkat kepada {{ $openSigner->name }} untuk memasukkan kata sandi akunnya.</flux:text>
                        <flux:input type="password" wire:model="chairPassword" label="Kata sandi pimpinan" badge="Wajib" required autocomplete="off" />
                        <div class="flex flex-wrap gap-2">
                            <flux:button type="submit" variant="primary" size="sm">Lanjutkan</flux:button>
                            <flux:button size="sm" wire:click="cancel">Batal</flux:button>
                        </div>
                    </form>
                @else
                    <flux:text>Dengan menyimpan, {{ $openSigner->name }} menyatakan telah membaca notula versi {{ $minute->version }} di bawah ini.</flux:text>

                    <div wire:ignore x-data="kanvasTandaTangan" class="space-y-2">
                        <div class="rounded-md border border-zinc-300 bg-white dark:border-zinc-600">
                            <canvas x-ref="kanvas" class="block h-48 w-full touch-none" aria-label="Kanvas tanda tangan"></canvas>
                        </div>
                        <p class="text-sm text-red-700 dark:text-red-400" x-show="galat" x-text="galat" role="alert"></p>
                        <div class="flex flex-wrap gap-2">
                            <flux:button size="sm" variant="primary" x-on:click="simpan()" x-bind:disabled="sibuk">Simpan tanda tangan</flux:button>
                            <flux:button size="sm" x-on:click="hapus()">Hapus coretan</flux:button>
                        </div>
                    </div>

                    <flux:checkbox wire:model="saveToProfile" :label="'Simpan juga sebagai tanda tangan tersimpan di profil '.$openSigner->name" />

                    <div class="flex flex-wrap gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                        @if ($savedSignatureUrl)
                            <img src="{{ $savedSignatureUrl }}" alt="Tanda tangan tersimpan" class="h-10 rounded border border-zinc-200 bg-white object-contain dark:border-zinc-600">
                        @endif
                        @if ($hasSavedSignature)
                            <flux:button size="sm" wire:click="signWithSaved"
                                wire:confirm="Gunakan tanda tangan tersimpan untuk menandatangani notula ini?">Pakai tanda tangan tersimpan</flux:button>
                        @endif
                        <flux:button size="sm" variant="ghost" wire:click="cancel">Batal</flux:button>
                    </div>
                @endif
            </div>
        @endif

        @if ($canRequestRevision || $canWithdraw)
            <div class="space-y-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                @if ($canRequestRevision)
                    <form wire:submit="requestRevision" novalidate class="space-y-3">
                        <flux:textarea wire:model="revisionNote" label="Minta revisi" badge="Wajib" required rows="3"
                            description="Tuliskan bagian yang perlu diperbaiki. Tanda tangan versi ini dibatalkan dan notula kembali ke notulis." />
                        <flux:button type="submit" size="sm">Kirim permintaan revisi</flux:button>
                    </form>
                @endif
                @if ($canWithdraw)
                    <div class="flex flex-wrap items-center gap-3">
                        <flux:button size="sm" wire:click="withdraw"
                            wire:confirm="Tarik pengajuan? Tanda tangan yang sudah dibubuhkan pada versi ini dibatalkan.">Tarik pengajuan</flux:button>
                        <flux:text class="text-sm">Kembalikan notula ke penyuntingan bila ada yang perlu diperbaiki.</flux:text>
                    </div>
                @endif
            </div>
        @endif

        {{-- Pratinjau versi yang diajukan (UC-08 langkah 1). --}}
        <article class="space-y-6 rounded-lg border border-zinc-200 p-6 dark:border-zinc-700" data-test="pratinjau-notula">
            <div>
                <flux:heading size="lg" level="2">Jalannya Rapat</flux:heading>
                <ol class="mt-3 list-decimal space-y-2 ps-6">
                    @foreach ($paragraphs as $paragraph)
                        <li wire:key="p-{{ $paragraph->id }}">{{ $speakers->replaceIn($paragraph->text) }}</li>
                    @endforeach
                </ol>
            </div>

            @foreach ($sections as $group)
                <div wire:key="bagian-{{ $group['section']->value }}">
                    <flux:heading size="lg" level="2">{{ $group['section']->label() }}</flux:heading>
                    <ul class="mt-2 list-disc space-y-1 ps-6">
                        @foreach ($group['items'] as $item)
                            <li wire:key="b-{{ $item->id }}">
                                {{ $speakers->replaceIn($item->text) }}
                                @if ($item->assignee || $item->due_date)
                                    <span class="text-sm text-zinc-500 dark:text-zinc-400">
                                        ({{ collect([$item->assignee ? 'Penanggung jawab: '.$item->assignee : null, $item->due_date ? 'Tenggat: '.MeetingTimeFormatter::hariTanggal($item->due_date) : null])->filter()->implode('; ') }})
                                    </span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </article>
    @endif
</section>
