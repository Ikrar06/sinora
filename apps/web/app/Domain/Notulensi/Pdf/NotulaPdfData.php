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

    private const POLA_PNG = '/^data:image\/png;base64,/';

    private const POLA_PNG_JPEG = '/^data:image\/(png|jpeg);base64,/';

    private const POLA_KODE_VERIFIKASI = '/^[A-Z0-9]{10}$/';

    /**
     * Semua batasan `notula_pdf_data.schema.json` diperiksa di sini agar data
     * yang salah gagal saat DTO dibangun, bukan saat PDF dirender. Termasuk
     * invarian yang masuk skema sejak kontrak 2.2: paragraf dan judul yang
     * hanya berisi spasi ditolak, dan setiap peran penanda tangan hanya boleh
     * muncul sekali (templat mengelompokkan tanda tangan per peran; tabel
     * `signatures` juga unik per peran).
     *
     * @param  Instansi  $instansi
     * @param  Rapat  $rapat
     * @param  array<int, string>  $jalannya_rapat  Satu paragraf per butir, tanpa nomor; label SPK_n sudah diganti nama.
     * @param  array<int, TindakLanjut>|null  $tindak_lanjut
     * @param  array<int, TandaTangan>  $tanda_tangan  Notulis wajib, pimpinan opsional; urutan tampil mengikuti urutan array.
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
        self::periksaInstansi($instansi);
        self::periksaRapat($rapat);
        self::periksaJalannyaRapat($jalannya_rapat);
        self::periksaTindakLanjut($tindak_lanjut);
        self::periksaTandaTangan($tanda_tangan);
        self::periksaVerifikasi($verifikasi);
        self::periksaMeta($meta);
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

        foreach (['instansi', 'rapat', 'jalannya_rapat', 'tanda_tangan', 'meta'] as $kunci) {
            self::objek($data[$kunci], $kunci);
        }
        foreach (['tindak_lanjut', 'verifikasi'] as $kunci) {
            if (($data[$kunci] ?? null) !== null) {
                self::objek($data[$kunci], $kunci);
            }
        }
        self::teks($data['tempat_tanggal_ttd'], 'tempat_tanggal_ttd');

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

    /**
     * @param  array<array-key, mixed>  $instansi
     */
    private static function periksaInstansi(array $instansi): void
    {
        self::teks(self::ambil($instansi, 'nama', 'instansi'), 'instansi.nama');
        self::teks(self::ambil($instansi, 'alamat', 'instansi'), 'instansi.alamat');

        $kop = self::ambil($instansi, 'kop_baris', 'instansi');
        if (! is_array($kop)) {
            throw self::galat('instansi.kop_baris harus berupa daftar teks.');
        }
        foreach (array_values($kop) as $i => $baris) {
            self::teks($baris, "instansi.kop_baris[{$i}]");
        }

        foreach (['logo_kiri_data_uri', 'logo_kanan_data_uri'] as $kunci) {
            $logo = self::teksAtauNull(self::ambil($instansi, $kunci, 'instansi'), "instansi.{$kunci}");
            if ($logo !== null) {
                self::pola($logo, self::POLA_PNG_JPEG, "instansi.{$kunci} harus data URI PNG atau JPEG.");
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $rapat
     */
    private static function periksaRapat(array $rapat): void
    {
        self::tidakKosong(self::teks(self::ambil($rapat, 'judul', 'rapat'), 'rapat.judul'), 'rapat.judul');

        foreach (['hari_tanggal', 'waktu', 'tempat', 'notulis'] as $kunci) {
            self::teks(self::ambil($rapat, $kunci, 'rapat'), "rapat.{$kunci}");
        }
        foreach (['pimpinan', 'peserta'] as $kunci) {
            self::teksAtauNull(self::ambil($rapat, $kunci, 'rapat'), "rapat.{$kunci}");
        }
    }

    /**
     * @param  array<array-key, mixed>  $paragraf
     */
    private static function periksaJalannyaRapat(array $paragraf): void
    {
        if ($paragraf === []) {
            throw self::galat('jalannya_rapat minimal berisi satu paragraf.');
        }

        foreach (array_values($paragraf) as $i => $teks) {
            self::tidakKosong(self::teks($teks, "jalannya_rapat[{$i}]"), "jalannya_rapat[{$i}]");
        }
    }

    /**
     * @param  array<array-key, mixed>|null  $tindakLanjut
     */
    private static function periksaTindakLanjut(?array $tindakLanjut): void
    {
        foreach (array_values($tindakLanjut ?? []) as $i => $butir) {
            $butir = self::objek($butir, "tindak_lanjut[{$i}]");
            self::teks(self::ambil($butir, 'teks', "tindak_lanjut[{$i}]"), "tindak_lanjut[{$i}].teks");
            foreach (['penanggung_jawab', 'tenggat'] as $kunci) {
                self::teksAtauNull(self::ambil($butir, $kunci, "tindak_lanjut[{$i}]"), "tindak_lanjut[{$i}].{$kunci}");
            }
        }
    }

    /**
     * @param  array<array-key, mixed>  $tandaTangan
     */
    private static function periksaTandaTangan(array $tandaTangan): void
    {
        $jumlah = count($tandaTangan);
        if ($jumlah < 1 || $jumlah > 2) {
            throw self::galat('tanda_tangan harus berisi satu atau dua penanda tangan.');
        }

        $peranTerpakai = [];
        foreach (array_values($tandaTangan) as $i => $ttd) {
            $jalur = "tanda_tangan[{$i}]";
            $ttd = self::objek($ttd, $jalur);

            $peran = self::teks(self::ambil($ttd, 'peran', $jalur), "{$jalur}.peran");
            if (! in_array($peran, self::PERAN, true)) {
                throw self::galat("{$jalur}.peran harus notulis atau pimpinan.");
            }
            if (in_array($peran, $peranTerpakai, true)) {
                throw self::galat("tanda_tangan tidak boleh memuat peran {$peran} lebih dari sekali.");
            }
            $peranTerpakai[] = $peran;

            foreach (['label', 'nama', 'waktu'] as $kunci) {
                self::teks(self::ambil($ttd, $kunci, $jalur), "{$jalur}.{$kunci}");
            }
            foreach (['jabatan', 'nip'] as $kunci) {
                self::teksAtauNull(self::ambil($ttd, $kunci, $jalur), "{$jalur}.{$kunci}");
            }

            $gambar = self::teks(self::ambil($ttd, 'gambar_data_uri', $jalur), "{$jalur}.gambar_data_uri");
            self::pola($gambar, self::POLA_PNG, "{$jalur}.gambar_data_uri harus data URI PNG.");
        }

        if (! in_array('notulis', $peranTerpakai, true)) {
            throw self::galat('tanda_tangan wajib memuat penanda tangan notulis.');
        }
    }

    /**
     * @param  array<array-key, mixed>|null  $verifikasi
     */
    private static function periksaVerifikasi(?array $verifikasi): void
    {
        if ($verifikasi === null) {
            return;
        }

        $kode = self::teks(self::ambil($verifikasi, 'kode', 'verifikasi'), 'verifikasi.kode');
        self::pola($kode, self::POLA_KODE_VERIFIKASI, 'verifikasi.kode harus 10 karakter huruf besar atau angka.');

        self::teks(self::ambil($verifikasi, 'url', 'verifikasi'), 'verifikasi.url');

        $qr = self::teks(self::ambil($verifikasi, 'qr_png_data_uri', 'verifikasi'), 'verifikasi.qr_png_data_uri');
        self::pola($qr, self::POLA_PNG, 'verifikasi.qr_png_data_uri harus data URI PNG.');
    }

    /**
     * @param  array<array-key, mixed>  $meta
     */
    private static function periksaMeta(array $meta): void
    {
        self::teks(self::ambil($meta, 'id_dokumen', 'meta'), 'meta.id_dokumen');
        self::teks(self::ambil($meta, 'dicetak_pada', 'meta'), 'meta.dicetak_pada');

        $versi = self::ambil($meta, 'versi', 'meta');
        if (! is_int($versi) || $versi < 1) {
            throw self::galat('meta.versi harus bilangan bulat minimal 1.');
        }

        $halaman = self::ambil($meta, 'halaman_total', 'meta');
        if ($halaman !== null && ! is_int($halaman)) {
            throw self::galat('meta.halaman_total harus bilangan bulat atau null.');
        }
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function ambil(array $data, string $kunci, string $induk): mixed
    {
        if (! array_key_exists($kunci, $data)) {
            throw self::galat("{$induk}.{$kunci} wajib ada.");
        }

        return $data[$kunci];
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function objek(mixed $nilai, string $jalur): array
    {
        if (! is_array($nilai)) {
            throw self::galat("{$jalur} harus berupa objek atau daftar.");
        }

        return $nilai;
    }

    private static function teks(mixed $nilai, string $jalur): string
    {
        if (! is_string($nilai)) {
            throw self::galat("{$jalur} harus berupa teks.");
        }

        return $nilai;
    }

    private static function teksAtauNull(mixed $nilai, string $jalur): ?string
    {
        if ($nilai !== null && ! is_string($nilai)) {
            throw self::galat("{$jalur} harus berupa teks atau null.");
        }

        return $nilai;
    }

    private static function tidakKosong(string $nilai, string $jalur): void
    {
        if (trim($nilai) === '') {
            throw self::galat("{$jalur} tidak boleh kosong.");
        }
    }

    private static function pola(string $nilai, string $pola, string $pesan): void
    {
        if (preg_match($pola, $nilai) !== 1) {
            throw self::galat($pesan);
        }
    }

    private static function galat(string $pesan): InvalidArgumentException
    {
        return new InvalidArgumentException($pesan);
    }
}
