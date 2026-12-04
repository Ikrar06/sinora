<?php

namespace App\Domain\Notulensi\Ai;

/**
 * Label tahap pemrosesan AI untuk pengguna (ROLE_A_WEB.md A6.3).
 */
final class StageLabel
{
    /**
     * Langkah yang ditampilkan ke pengguna; tahap teknis kontrak dikelompokkan (urutan kontrak 2.x).
     *
     * @var array<string, array{label: string, stages: list<string>}>
     */
    public const STEPS = [
        'audio' => ['label' => 'Audio', 'stages' => ['normalize']],
        'pembicara' => ['label' => 'Pembicara', 'stages' => ['diarize']],
        'transkripsi' => ['label' => 'Transkripsi', 'stages' => ['transcribe', 'clean']],
        'topik' => ['label' => 'Topik', 'stages' => ['segment']],
        'notula' => ['label' => 'Notula', 'stages' => ['extract', 'compose']],
        'validasi' => ['label' => 'Validasi', 'stages' => ['validate']],
    ];

    /**
     * Status tiap langkah untuk stepper: `selesai`, `berjalan`, `gagal`, atau `menunggu`.
     * Tahap tak dikenal (web menampilkan tahap menurut nilai `stage`, bukan urutan tetap) membuat
     * semua langkah `menunggu`, kecuali `done` yang membuat semuanya `selesai`.
     *
     * @return list<array{key: string, label: string, state: string}>
     */
    public static function steps(?string $stage, bool $failed = false): array
    {
        $current = null;
        foreach (array_keys(self::STEPS) as $i => $key) {
            if (in_array($stage, self::STEPS[$key]['stages'], true)) {
                $current = $i;
            }
        }

        $steps = [];
        foreach (array_keys(self::STEPS) as $i => $key) {
            $state = match (true) {
                $stage === 'done' => 'selesai',
                $current === null => 'menunggu',
                $i < $current => 'selesai',
                $i === $current => $failed ? 'gagal' : 'berjalan',
                default => 'menunggu',
            };
            $steps[] = ['key' => $key, 'label' => self::STEPS[$key]['label'], 'state' => $state];
        }

        return $steps;
    }

    public static function for(?string $stage): string
    {
        return match ($stage) {
            'normalize' => 'Menormalkan audio',
            'diarize' => 'Mengenali pembicara',
            'transcribe' => 'Mentranskripsi',
            'clean' => 'Membersihkan transkrip',
            'segment' => 'Membagi topik',
            'extract' => 'Mengekstrak pokok bahasan',
            'compose' => 'Menyusun jalannya rapat',
            'validate' => 'Memvalidasi sumber',
            'done' => 'Selesai',
            default => 'Memproses',
        };
    }
}
