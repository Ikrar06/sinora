@use('App\Domain\Notulensi\Ai\AiErrorLabel')
@use('App\Domain\Notulensi\Ai\AiJobRetry')
@use('App\Domain\Notulensi\Ai\StageLabel')
@use('App\Domain\Notulensi\Ai\ProcessingEstimate')
@use('App\Enums\AiJobStatus')
@use('App\Enums\UploadStatus')

<div>
    @if ($visible)
        <div class="space-y-5 rounded-lg border border-zinc-200 p-6 dark:border-zinc-700" data-test="panel-rekaman">
            <div class="space-y-1">
                <flux:heading size="lg" level="2">Rekaman</flux:heading>
                <flux:text>Rekaman diunggah langsung ke layanan AI, lalu diproses menjadi draf notula.</flux:text>
            </div>

            @if ($recordings->isNotEmpty())
                <ul class="divide-y divide-zinc-200 border-y border-zinc-200 text-sm dark:divide-zinc-700 dark:border-zinc-700">
                    @foreach ($recordings as $recording)
                        <li wire:key="rekaman-{{ $recording->id }}" class="flex flex-wrap items-center gap-2 py-3">
                            {{-- Lebar minimum: di layar sempit status dan tombol hapus turun ke baris berikutnya. --}}
                            <div class="min-w-48 flex-1">
                                <div class="truncate font-medium">{{ $recording->filename }}</div>
                                <div class="text-zinc-500 tabular-nums dark:text-zinc-400">
                                    {{ implode(', ', array_filter([
                                        $recording->size_bytes ? number_format($recording->size_bytes / 1048576, 1, ',', '.').' MB' : null,
                                        $recording->duration_ms ? 'durasi '.gmdate($recording->duration_ms >= 3600000 ? 'G:i:s' : 'i:s', intdiv($recording->duration_ms, 1000)) : null,
                                    ])) }}
                                </div>
                            </div>
                            <flux:badge size="sm" :color="match ($recording->upload_status) {
                                UploadStatus::Ready => $processed ? 'zinc' : 'green',
                                UploadStatus::Receiving => 'amber',
                                default => 'zinc',
                            }">{{ match ($recording->upload_status) {
                                UploadStatus::Ready => $processed ? 'Sudah diproses' : 'Siap diproses',
                                UploadStatus::Receiving => 'Belum selesai diunggah',
                                UploadStatus::Failed => 'Gagal',
                                UploadStatus::Deleted => 'Terhapus',
                            } }}</flux:badge>
                            @if ($canDelete && $recording->purged_at === null && $recording->upload_status !== UploadStatus::Deleted)
                                <flux:button size="sm" variant="ghost" icon="trash" wire:click="hapusRekaman({{ $recording->id }})"
                                    wire:confirm="{{ $processed
                                        ? 'Hapus audio rekaman ini? Transkrip dan notula tetap tersimpan, tetapi audio tidak dapat diputar lagi untuk memeriksa transkrip. Tindakan ini tidak dapat dibatalkan.'
                                        : 'Hapus rekaman ini? Tindakan ini tidak dapat dibatalkan.' }}"
                                    wire:loading.attr="disabled" wire:target="hapusRekaman({{ $recording->id }})"
                                    aria-label="Hapus rekaman {{ $recording->filename }}" data-test="hapus-rekaman-{{ $recording->id }}">Hapus</flux:button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($canManage)
                {{-- Rekam langsung (KF-04, KF-05, KNF-10, KNF-16; resources/js/recording/). Audio dikirim per potongan 10 detik
                     lewat antrean IndexedDB; transkrip live hanya pratinjau dan tidak disimpan. --}}
                <div wire:ignore x-data="perekamLangsung" data-meeting-id="{{ $meeting->id }}" class="space-y-3 rounded-md border border-zinc-200 p-4 dark:border-zinc-700" data-test="rekam-langsung">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div class="font-medium">Rekam langsung</div>
                            <flux:text class="text-sm">Rekam rapat dari peramban ini. Audio tersimpan di perangkat dulu, jadi tidak hilang bila koneksi terputus.</flux:text>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <flux:button x-show="keadaan === 'siap'" variant="primary" icon="microphone" x-on:click="mulai()">Mulai merekam</flux:button>
                            <flux:button x-show="keadaan === 'merekam'" x-cloak icon="pause" x-on:click="jeda()">Jeda</flux:button>
                            <flux:button x-show="keadaan === 'jeda'" x-cloak icon="play" x-on:click="lanjut()">Lanjutkan</flux:button>
                            <flux:button x-show="keadaan === 'merekam' || keadaan === 'jeda'" x-cloak variant="danger" icon="stop" x-on:click="hentikan()">Hentikan</flux:button>
                        </div>
                    </div>

                    {{-- Pemberitahuan perekaman (KNF-10), dicatat ke log audit saat disetujui. --}}
                    <div x-show="keadaan === 'izin'" x-cloak class="space-y-3 rounded-md border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-700 dark:bg-amber-950" role="dialog" aria-labelledby="judul-izin-rekam">
                        <div id="judul-izin-rekam" class="font-semibold">Pemberitahuan perekaman</div>
                        <p>Rapat ini akan direkam untuk penyusunan notula. Beri tahu seluruh peserta bahwa rapat direkam sebelum melanjutkan. Rekaman diproses di layanan AI milik instansi dan tidak dikirim ke layanan pihak ketiga.</p>
                        <div class="flex flex-wrap gap-2">
                            <flux:button size="sm" variant="primary" x-on:click="setuju()">Peserta sudah diberi tahu, mulai merekam</flux:button>
                            <flux:button size="sm" variant="ghost" x-on:click="batalIzin()">Batal</flux:button>
                        </div>
                    </div>

                    <div x-show="keadaan === 'merekam' || keadaan === 'jeda' || keadaan === 'menyelesaikan'" x-cloak class="space-y-3">
                        <div class="flex flex-wrap items-center gap-3 text-sm">
                            <span class="inline-flex items-center gap-2 font-medium">
                                <span class="size-2.5 rounded-full" x-bind:class="keadaan === 'merekam' ? 'motion-safe:animate-pulse bg-red-600' : 'bg-zinc-400'"></span>
                                <span x-text="keadaan === 'jeda' ? 'Dijeda' : (keadaan === 'menyelesaikan' ? 'Menyelesaikan' : 'Merekam')"></span>
                            </span>
                            <span class="font-mono tabular-nums" x-text="durasi" aria-label="Durasi rekaman"></span>
                            <div class="h-2 w-32 overflow-hidden rounded bg-zinc-200 dark:bg-zinc-700" aria-hidden="true">
                                <div class="h-2 bg-green-600 transition-[width] duration-100" x-bind:style="`width: ${Math.round(levelSuara * 100)}%`"></div>
                            </div>
                            <span class="text-zinc-600 dark:text-zinc-400" x-text="`${terkirim} potongan terkirim` + (tertunda > 0 ? `, ${tertunda} menunggu` : '')"></span>
                            <flux:badge size="sm" color="amber" x-show="offline" x-cloak>Offline</flux:badge>
                        </div>

                        <div class="space-y-1">
                            <div class="flex items-center gap-2 text-sm font-medium">
                                Transkrip live
                                <flux:badge size="sm" color="zinc">pratinjau, tidak disimpan</flux:badge>
                                <span class="text-xs text-zinc-500" x-show="liveStatus === 'menyambung'" x-cloak x-text="liveUlang ? 'terputus, menyambung ulang…' : 'menyambung…'" data-test="live-menyambung">menyambung…</span>
                                <span class="text-xs text-amber-700 dark:text-amber-400" x-show="liveStatus === 'gagal'" x-cloak>tidak tersedia; perekaman tetap berjalan</span>
                            </div>
                            <div x-ref="transkrip" class="max-h-56 space-y-1 overflow-y-auto rounded-md bg-zinc-50 p-3 text-sm leading-relaxed dark:bg-zinc-800" aria-live="polite">
                                <template x-for="(baris, i) in finals" :key="i">
                                    <p><span class="me-2 font-mono text-xs text-zinc-400" x-text="baris.start"></span><span x-text="baris.text"></span></p>
                                </template>
                                <p x-show="partial" class="text-zinc-400 italic" x-text="partial"></p>
                                <p x-show="finals.length === 0 && !partial" class="text-zinc-400">Transkrip muncul di sini saat ada yang berbicara.</p>
                            </div>
                        </div>
                    </div>

                    <template x-for="sesi in sesiTertunda" :key="sesi.uploadId">
                        <div x-show="keadaan === 'siap'" class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-amber-300 bg-amber-50 p-3 text-sm dark:border-amber-700 dark:bg-amber-950">
                            <span x-text="`Rekaman ${sesi.filename} belum selesai terkirim (${sesi.bagianTerakhir} potongan tersimpan di perangkat ini).`"></span>
                            <flux:button size="sm" variant="primary" x-on:click="lanjutkanSesi(sesi)">Kirim dan selesaikan</flux:button>
                        </div>
                    </template>

                    <p x-show="info" x-cloak x-text="info" aria-live="polite" class="text-sm text-zinc-600 dark:text-zinc-400"></p>
                    <p x-show="galat" x-cloak x-text="galat" role="alert" class="text-sm font-medium text-red-700 dark:text-red-400"></p>
                </div>

                {{-- Unggah dari peramban (resources/js/ai-upload/). wire:ignore menjaga progres saat komponen dirender ulang. --}}
                <div wire:ignore x-data="panelRekaman" data-meeting-id="{{ $meeting->id }}" class="space-y-3" data-test="unggah-rekaman">
                    <div class="flex flex-wrap items-center gap-3">
                        <label class="relative inline-flex h-10 cursor-pointer items-center gap-2 rounded-lg border border-zinc-200 bg-white px-4 text-sm font-medium shadow-xs hover:bg-zinc-50 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-accent dark:border-zinc-600 dark:bg-zinc-800 dark:hover:bg-zinc-700">
                            <flux:icon.paper-clip variant="micro" class="size-4" />
                            Pilih berkas
                            <input type="file" x-ref="berkas" x-on:change="pilih($event)" x-bind:disabled="sibuk" class="sr-only"
                                accept=".mp3,.m4a,.wav,.ogg,.webm,.mp4,audio/*,video/mp4" aria-label="Berkas rekaman">
                        </label>
                        <span class="min-w-0 truncate text-sm text-zinc-500 dark:text-zinc-400" x-text="berkas ? berkas.name : 'Belum ada berkas dipilih'"></span>
                        <flux:button icon="arrow-up-tray" x-on:click="unggah()" x-bind:disabled="sibuk || ! berkas">Unggah rekaman</flux:button>
                    </div>
                    <flux:text>Format MP3, M4A, WAV, OGG, WEBM, atau MP4, paling lama 4 jam.</flux:text>

                    <div x-show="sibuk || persen === 100" x-cloak class="space-y-1">
                        <div class="h-2 w-full overflow-hidden rounded bg-zinc-200 dark:bg-zinc-700">
                            <div class="h-2 rounded-full bg-accent transition-[width] ease-out" x-bind:style="`width: ${persen}%`"></div>
                        </div>
                        <div class="text-sm text-zinc-600 dark:text-zinc-400" x-text="keterangan" aria-live="polite"></div>
                    </div>
                    <p x-show="galat" x-cloak x-text="galat" role="alert" class="text-sm font-medium text-red-700 dark:text-red-400"></p>
                </div>

                {{-- Setelah pemrosesan gagal, tombolnya ada di kotak status (Lanjutkan atau Proses dari awal). --}}
                @if ($canProcess && $job?->status !== AiJobStatus::Failed)
                    <flux:button variant="primary" icon="sparkles" wire:click="proses" wire:loading.attr="disabled">Proses menjadi draf notula</flux:button>
                @endif
            @endif

            @if ($job)
                <div @if ($polling) wire:poll.5s="perbaruiStatus" @endif class="space-y-3 border-t border-zinc-200 pt-4 text-sm dark:border-zinc-700" data-test="status-proses" aria-live="polite">
                    @switch ($job->status)
                        @case (AiJobStatus::Pending)
                            <div class="font-medium">Menunggu dikirim ke layanan AI</div>
                            @break
                        @case (AiJobStatus::Queued)
                            <div class="font-medium">Dalam antrean layanan AI</div>
                            <x-ai-stepper :steps="StageLabel::steps(null)" />
                            @if ($audioMs)
                                <div class="text-zinc-600 dark:text-zinc-400" data-test="perkiraan-waktu">Setelah mulai, pemrosesan memakan waktu {{ ProcessingEstimate::duration(ProcessingEstimate::totalSeconds($audioMs)) }}.</div>
                            @endif
                            @break
                        @case (AiJobStatus::Running)
                            <x-ai-stepper :steps="StageLabel::steps($job->stage)" />
                            <div class="font-medium">{{ StageLabel::for($job->stage) }} ({{ (int) round($job->progress * 100) }}%)</div>
                            <div class="h-2 w-full overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700" role="progressbar" aria-label="Kemajuan pemrosesan AI" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) round($job->progress * 100) }}">
                                <div class="h-2 rounded-full bg-accent transition-[width] duration-700 ease-out" style="width: {{ (int) round($job->progress * 100) }}%"></div>
                            </div>
                            @php
                                $sisa = ProcessingEstimate::remainingSeconds($job->progress, $job->started_at, $audioMs, now());
                                $bagian = array_filter([
                                    $job->started_at ? 'Berjalan '.ProcessingEstimate::elapsed($job->started_at, now()) : null,
                                    $sisa !== null ? ProcessingEstimate::duration($sisa).' lagi' : null,
                                ]);
                            @endphp
                            @if ($bagian)
                                <div class="text-zinc-600 dark:text-zinc-400" data-test="perkiraan-waktu">{{ ucfirst(implode(', ', $bagian)) }}</div>
                            @endif
                            @break
                        @case (AiJobStatus::Succeeded)
                            @if ($job->result_imported_at)
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="font-medium text-green-700 dark:text-green-400">Draf notula siap.</div>
                                    <flux:button size="sm" icon="document-text" :href="route('meetings.editor', $meeting)">Buka Editor Notula</flux:button>
                                </div>
                            @else
                                <div class="font-medium">Menyimpan hasil AI</div>
                            @endif
                            @break
                        @case (AiJobStatus::Failed)
                            <x-ai-stepper :steps="StageLabel::steps($job->stage, failed: true)" />
                            <div class="font-medium text-red-700 dark:text-red-400">
                                Pemrosesan AI gagal{{ $job->stage && $job->stage !== 'done' ? ' saat '.mb_strtolower(StageLabel::for($job->stage)) : '' }}. {{ AiErrorLabel::for($job->error_code) }}
                            </div>
                            @if ($job->error_message)
                                <div class="text-zinc-600 dark:text-zinc-400">{{ $job->error_message }}</div>
                            @endif
                            <div class="text-xs text-zinc-500 dark:text-zinc-400">Kode galat: {{ $job->error_code ?? 'tidak diketahui' }}</div>
                            @if ($canResume)
                                <div class="text-zinc-600 dark:text-zinc-400">Rekaman tetap tersimpan. Lanjutkan untuk memproses ulang mulai dari tahap yang gagal; tahap yang sudah selesai tidak diulang.</div>
                            @elseif ($canProcess && AiJobRetry::isAudioError($job))
                                <div class="text-zinc-600 dark:text-zinc-400">Unggah rekaman lain, lalu proses dari awal.</div>
                            @elseif ($canProcess)
                                <div class="text-zinc-600 dark:text-zinc-400">Rekaman tetap tersimpan; proses dari awal untuk mencoba lagi.</div>
                            @endif
                            @if ($canResume || $canProcess)
                                <div class="flex flex-wrap gap-2 pt-1">
                                    @if ($canResume)
                                        <flux:button size="sm" variant="primary" icon="arrow-path" wire:click="lanjutkan" wire:loading.attr="disabled">Lanjutkan pemrosesan</flux:button>
                                    @endif
                                    @if ($canProcess)
                                        <flux:button size="sm" :variant="$canResume ? 'ghost' : 'primary'" icon="sparkles" wire:click="proses" wire:loading.attr="disabled"
                                            :wire:confirm="$canResume ? 'Proses dari awal mengulang semua tahap dan memakan waktu lebih lama. Lanjutkan?' : null">Proses dari awal</flux:button>
                                    @endif
                                </div>
                            @endif
                            @break
                    @endswitch
                </div>
            @endif
        </div>
    @endif
</div>
