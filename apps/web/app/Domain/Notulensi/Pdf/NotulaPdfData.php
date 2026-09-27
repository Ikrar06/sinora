<?php

namespace App\Domain\Notulensi\Pdf;

use InvalidArgumentException;
use JsonSerializable;

/**
 * Data templat PDF notula 2.0 (ROLE_A_WEB.md B6.5).
 *
 * Templat `pdf.notula` (milik C) menerima satu variabel `$doc` bertipe kelas
 * ini. Bentuk JSON-nya adalah `contracts/schemas/notula_pdf_data.schema.json`;
 * nama properti sengaja snake_case agar sama dengan kunci skema.
 *
 * @phpstan-type Instansi array{nama: string, alamat: string, kop_baris: array<int, string>, logo_kiri_data_uri: string|null, logo_kanan_data_uri: string|null}
 * @phpstan-type Rapat array{judul: string, hari_tanggal: string, waktu: string, tempat: string, pimpinan: string|null, peserta: string|null, notulis: string}
 * @phpstan-type TindakLanjut array{teks: string, penanggung_jawab: string|null, tenggat: string|null}
 * @phpstan-type TandaTangan array{peran: string, label: string, nama: string, jabatan: string|null, nip: string|null, gambar_data_uri: string, waktu: string}
 * @phpstan-type Verifikasi array{kode: string, url: string, qr_png_data_uri: string}
 * @phpstan-type Meta array{id_dokumen: string, versi: int, dicetak_pada: string, halaman_total: int|null}
 */
final readonly class NotulaPdfData implements JsonSerializable
{
    private const PERAN = ['notulis', 'pimpinan'];

    private const KUNCI_WAJIB = [
        'instansi',
        'rapat',
        'jalannya_rapat',
        'tanda_tangan',
        'tempat_tanggal_ttd',
        'verifikasi',
        'meta',
    ];

    /**
     * @param  Instansi  $instansi
     * @param  Rapat  $rapat
     * @param  array<int, string>  $jalannya_rapat  Satu paragraf per butir, tanpa nomor; label SPK_n sudah diganti nama.
     * @param  array<int, TindakLanjut>|null  $tindak_lanjut
     * @param  array<int, TandaTangan>  $tanda_tangan  Notulis wajib, pimpinan opsional (peran divalidasi saat runtime); urutan tampil mengikuti urutan array.
     * @param  Verifikasi|null  $verifikasi  null jika verifikasi QR belum aktif.
     * @param  Meta  $meta
     */
    public function __construct(
        public array $instansi,
        public array $rapat,
        public array $jalannya_rapat,
        public ?array $tindak_lanjut,
        public array $tanda_tangan,
        public string $tempat_tanggal_ttd,
        public ?array $verifikasi,
        public array $meta,
    ) {
        if ($jalannya_rapat === []) {
            throw new InvalidArgumentException('Jalannya rapat minimal berisi satu paragraf.');
        }

        $jumlah = count($tanda_tangan);
        if ($jumlah < 1 || $jumlah > 2) {
            throw new InvalidArgumentException('Tanda tangan harus berjumlah satu atau dua.');
        }

        foreach ($tanda_tangan as $ttd) {
            if (! in_array($ttd['peran'], self::PERAN, true)) {
                throw new InvalidArgumentException('Peran penanda tangan harus notulis atau pimpinan.');
            }
        }

        if (! in_array('notulis', array_column($tanda_tangan, 'peran'), true)) {
            throw new InvalidArgumentException('Tanda tangan notulis wajib ada.');
        }
    }

    /**
     * Membangun DTO dari array berbentuk JSON skema (misalnya fixture kontrak).
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $hilang = array_diff(self::KUNCI_WAJIB, array_keys($data));
        if ($hilang !== []) {
            throw new InvalidArgumentException('Kunci wajib tidak ada: '.implode(', ', $hilang).'.');
        }

        return new self(
            instansi: $data['instansi'],
            rapat: $data['rapat'],
            jalannya_rapat: $data['jalannya_rapat'],
            tindak_lanjut: $data['tindak_lanjut'] ?? null,
            tanda_tangan: $data['tanda_tangan'],
            tempat_tanggal_ttd: $data['tempat_tanggal_ttd'],
            verifikasi: $data['verifikasi'],
            meta: $data['meta'],
        );
    }

    /**
     * Bentuk sesuai skema: urutan kunci mengikuti skema, daftar selalu
     * berindeks 0..n, dan `tindak_lanjut` dihilangkan bila null karena
     * skema tidak mengizinkan nilai null untuk kunci itu.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'instansi' => [
                'nama' => $this->instansi['nama'],
                'alamat' => $this->instansi['alamat'],
                'kop_baris' => array_values($this->instansi['kop_baris']),
                'logo_kiri_data_uri' => $this->instansi['logo_kiri_data_uri'],
                'logo_kanan_data_uri' => $this->instansi['logo_kanan_data_uri'],
            ],
            'rapat' => [
                'judul' => $this->rapat['judul'],
                'hari_tanggal' => $this->rapat['hari_tanggal'],
                'waktu' => $this->rapat['waktu'],
                'tempat' => $this->rapat['tempat'],
                'pimpinan' => $this->rapat['pimpinan'],
                'peserta' => $this->rapat['peserta'],
                'notulis' => $this->rapat['notulis'],
            ],
            'jalannya_rapat' => array_values($this->jalannya_rapat),
        ];

        if ($this->tindak_lanjut !== null) {
            $data['tindak_lanjut'] = array_map(fn (array $butir): array => [
                'teks' => $butir['teks'],
                'penanggung_jawab' => $butir['penanggung_jawab'],
                'tenggat' => $butir['tenggat'],
            ], array_values($this->tindak_lanjut));
        }

        $data['tanda_tangan'] = array_map(fn (array $ttd): array => [
            'peran' => $ttd['peran'],
            'label' => $ttd['label'],
            'nama' => $ttd['nama'],
            'jabatan' => $ttd['jabatan'],
            'nip' => $ttd['nip'],
            'gambar_data_uri' => $ttd['gambar_data_uri'],
            'waktu' => $ttd['waktu'],
        ], array_values($this->tanda_tangan));

        $data['tempat_tanggal_ttd'] = $this->tempat_tanggal_ttd;

        $data['verifikasi'] = $this->verifikasi === null ? null : [
            'kode' => $this->verifikasi['kode'],
            'url' => $this->verifikasi['url'],
            'qr_png_data_uri' => $this->verifikasi['qr_png_data_uri'],
        ];

        $data['meta'] = [
            'id_dokumen' => $this->meta['id_dokumen'],
            'versi' => $this->meta['versi'],
            'dicetak_pada' => $this->meta['dicetak_pada'],
            'halaman_total' => $this->meta['halaman_total'],
        ];

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
