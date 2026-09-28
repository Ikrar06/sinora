<?php

namespace Tests\Unit\Domain\Notulensi\Pdf;

use App\Domain\Notulensi\Pdf\NotulaPdfData;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\ContractSchema;

/**
 * DTO NotulaPdfData 2.0 (B6.5) diuji terhadap
 * `contracts/schemas/notula_pdf_data.schema.json` memakai kedua fixture.
 */
class NotulaPdfDataTest extends TestCase
{
    private const SKEMA = 'notula_pdf_data.schema.json';

    /**
     * @return array<string, array{string}>
     */
    public static function fixtures(): array
    {
        return [
            'lengkap' => ['notula_pdf_data.example.json'],
            'minimal' => ['notula_pdf_data.minimal.example.json'],
        ];
    }

    #[DataProvider('fixtures')]
    public function test_fixture_menghasilkan_json_yang_valid_terhadap_skema(string $fixture): void
    {
        $doc = NotulaPdfData::fromArray(ContractSchema::fixture($fixture));

        $this->assertSame([], ContractSchema::errors(self::SKEMA, $doc));
    }

    #[DataProvider('fixtures')]
    public function test_fixture_kembali_utuh_setelah_melewati_dto(string $fixture): void
    {
        $data = ContractSchema::fixture($fixture);

        $json = json_encode(NotulaPdfData::fromArray($data), JSON_THROW_ON_ERROR);

        $this->assertEquals($data, json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_tindak_lanjut_null_dihilangkan_dan_verifikasi_null_dipertahankan(): void
    {
        $data = ContractSchema::fixture('notula_pdf_data.minimal.example.json');
        $data['tindak_lanjut'] = null;

        $array = NotulaPdfData::fromArray($data)->toArray();

        $this->assertArrayNotHasKey('tindak_lanjut', $array);
        $this->assertArrayHasKey('verifikasi', $array);
        $this->assertNull($array['verifikasi']);
        $this->assertSame([], ContractSchema::errors(self::SKEMA, $array));
    }

    public function test_tindak_lanjut_kosong_tetap_dikirim_sebagai_array(): void
    {
        $data = ContractSchema::fixture('notula_pdf_data.minimal.example.json');
        $data['tindak_lanjut'] = [];

        $array = NotulaPdfData::fromArray($data)->toArray();

        $this->assertSame([], $array['tindak_lanjut']);
        $this->assertSame([], ContractSchema::errors(self::SKEMA, $array));
    }

    public function test_daftar_berindeks_tidak_berurutan_tetap_menjadi_array_json(): void
    {
        $data = ContractSchema::fixture('notula_pdf_data.example.json');
        $data['jalannya_rapat'] = [3 => 'Paragraf pertama.', 7 => 'Paragraf kedua.'];
        $data['tanda_tangan'] = [5 => $data['tanda_tangan'][0]];
        $data['instansi']['kop_baris'] = [2 => 'PEMERINTAH KOTA MAKASSAR'];

        $array = NotulaPdfData::fromArray($data)->toArray();

        $this->assertSame(['Paragraf pertama.', 'Paragraf kedua.'], $array['jalannya_rapat']);
        $this->assertSame([], ContractSchema::errors(self::SKEMA, $array));
    }

    private const LENGKAP = 'notula_pdf_data.example.json';

    private const MINIMAL = 'notula_pdf_data.minimal.example.json';

    private const JPEG = 'data:image/jpeg;base64,/9j/4AAQSkZJRg==';

    /**
     * Data yang ditolak DTO dan juga ditolak skema kontrak.
     *
     * @return array<string, array{string, callable(array<string, mixed>): array<string, mixed>, string}>
     */
    public static function pelanggaranInvarian(): array
    {
        return [
            'jalannya rapat kosong' => [self::MINIMAL, function (array $d): array {
                $d['jalannya_rapat'] = [];

                return $d;
            }, 'jalannya_rapat minimal berisi satu paragraf.'],
            'paragraf kosong' => [self::MINIMAL, function (array $d): array {
                $d['jalannya_rapat'][1] = '';

                return $d;
            }, 'jalannya_rapat[1] tidak boleh kosong.'],
            'judul kosong' => [self::MINIMAL, function (array $d): array {
                $d['rapat']['judul'] = '';

                return $d;
            }, 'rapat.judul tidak boleh kosong.'],
            'judul hilang' => [self::MINIMAL, function (array $d): array {
                unset($d['rapat']['judul']);

                return $d;
            }, 'rapat.judul wajib ada.'],
            'instansi bukan objek' => [self::MINIMAL, function (array $d): array {
                $d['instansi'] = 'Brida';

                return $d;
            }, 'instansi harus berupa objek atau daftar.'],
            'kop bukan daftar' => [self::MINIMAL, function (array $d): array {
                $d['instansi']['kop_baris'] = 'PEMERINTAH KOTA MAKASSAR';

                return $d;
            }, 'instansi.kop_baris harus berupa daftar teks.'],
            'logo SVG' => [self::MINIMAL, function (array $d): array {
                $d['instansi']['logo_kanan_data_uri'] = 'data:image/svg+xml;base64,PHN2Zz4=';

                return $d;
            }, 'instansi.logo_kanan_data_uri harus data URI PNG atau JPEG.'],
            'tanpa tanda tangan' => [self::MINIMAL, function (array $d): array {
                $d['tanda_tangan'] = [];

                return $d;
            }, 'tanda_tangan harus berisi satu atau dua penanda tangan.'],
            'tiga tanda tangan' => [self::MINIMAL, function (array $d): array {
                $d['tanda_tangan'][] = $d['tanda_tangan'][0];

                return $d;
            }, 'tanda_tangan harus berisi satu atau dua penanda tangan.'],
            'peran tidak dikenal' => [self::MINIMAL, function (array $d): array {
                $d['tanda_tangan'] = [['peran' => 'sekretaris'] + $d['tanda_tangan'][0]];

                return $d;
            }, 'tanda_tangan[0].peran harus notulis atau pimpinan.'],
            'tanpa notulis' => [self::MINIMAL, function (array $d): array {
                $d['tanda_tangan'] = [$d['tanda_tangan'][1]];

                return $d;
            }, 'tanda_tangan wajib memuat penanda tangan notulis.'],
            'tanda tangan JPEG' => [self::MINIMAL, function (array $d): array {
                $d['tanda_tangan'][0]['gambar_data_uri'] = self::JPEG;

                return $d;
            }, 'tanda_tangan[0].gambar_data_uri harus data URI PNG.'],
            'tanda tangan berupa path berkas' => [self::MINIMAL, function (array $d): array {
                $d['tanda_tangan'][1]['gambar_data_uri'] = 'signatures/pimpinan.png';

                return $d;
            }, 'tanda_tangan[1].gambar_data_uri harus data URI PNG.'],
            'NIP berupa angka' => [self::MINIMAL, function (array $d): array {
                $d['tanda_tangan'][1]['nip'] = 198001012005011001;

                return $d;
            }, 'tanda_tangan[1].nip harus berupa teks atau null.'],
            'tindak lanjut tanpa teks' => [self::LENGKAP, function (array $d): array {
                unset($d['tindak_lanjut'][0]['teks']);

                return $d;
            }, 'tindak_lanjut[0].teks wajib ada.'],
            'kode verifikasi huruf kecil' => [self::LENGKAP, function (array $d): array {
                $d['verifikasi']['kode'] = 'abcde12345';

                return $d;
            }, 'verifikasi.kode harus 10 karakter huruf besar atau angka.'],
            'QR JPEG' => [self::LENGKAP, function (array $d): array {
                $d['verifikasi']['qr_png_data_uri'] = self::JPEG;

                return $d;
            }, 'verifikasi.qr_png_data_uri harus data URI PNG.'],
            'versi 0' => [self::MINIMAL, function (array $d): array {
                $d['meta']['versi'] = 0;

                return $d;
            }, 'meta.versi harus bilangan bulat minimal 1.'],
            'versi berupa teks' => [self::MINIMAL, function (array $d): array {
                $d['meta']['versi'] = '2';

                return $d;
            }, 'meta.versi harus bilangan bulat minimal 1.'],
            'jumlah halaman berupa teks' => [self::MINIMAL, function (array $d): array {
                $d['meta']['halaman_total'] = 'satu';

                return $d;
            }, 'meta.halaman_total harus bilangan bulat atau null.'],
        ];
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $ubah
     */
    #[DataProvider('pelanggaranInvarian')]
    public function test_konstruktor_menolak_data_yang_melanggar_invarian(string $fixture, callable $ubah, string $pesan): void
    {
        $data = $ubah(ContractSchema::fixture($fixture));

        // Skema juga menolak data ini, jadi DTO tidak lebih longgar dari kontrak.
        $this->assertNotSame([], ContractSchema::errors(self::SKEMA, $data));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($pesan);

        NotulaPdfData::fromArray($data);
    }

    /**
     * Aturan yang sengaja lebih ketat dari skema: skema menerima data ini,
     * tetapi PDF-nya akan cacat (paragraf kosong bernomor, tanda tangan hilang
     * karena templat mengelompokkan per peran).
     *
     * @return array<string, array{callable(array<string, mixed>): array<string, mixed>, string}>
     */
    public static function lebihKetatDariSkema(): array
    {
        return [
            'paragraf hanya spasi' => [function (array $d): array {
                $d['jalannya_rapat'][0] = '   ';

                return $d;
            }, 'jalannya_rapat[0] tidak boleh kosong.'],
            'judul hanya spasi' => [function (array $d): array {
                $d['rapat']['judul'] = ' ';

                return $d;
            }, 'rapat.judul tidak boleh kosong.'],
            'dua notulis' => [function (array $d): array {
                $d['tanda_tangan'][1] = $d['tanda_tangan'][0];

                return $d;
            }, 'tanda_tangan tidak boleh memuat peran notulis lebih dari sekali.'],
        ];
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $ubah
     */
    #[DataProvider('lebihKetatDariSkema')]
    public function test_konstruktor_lebih_ketat_dari_skema_untuk_data_yang_merusak_pdf(callable $ubah, string $pesan): void
    {
        $data = $ubah(ContractSchema::fixture(self::MINIMAL));

        $this->assertSame([], ContractSchema::errors(self::SKEMA, $data));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($pesan);

        NotulaPdfData::fromArray($data);
    }

    public function test_logo_jpeg_dan_jumlah_halaman_kosong_diterima(): void
    {
        $data = ContractSchema::fixture(self::MINIMAL);
        $data['instansi']['logo_kiri_data_uri'] = self::JPEG;
        $data['meta']['halaman_total'] = null;

        $doc = NotulaPdfData::fromArray($data);

        $this->assertSame([], ContractSchema::errors(self::SKEMA, $doc));
    }

    public function test_from_array_menolak_kunci_wajib_yang_hilang(): void
    {
        $data = ContractSchema::fixture('notula_pdf_data.minimal.example.json');
        unset($data['verifikasi'], $data['meta']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Kunci wajib tidak ada: verifikasi, meta.');

        NotulaPdfData::fromArray($data);
    }

    public function test_validator_skema_benar_benar_menolak_data_tidak_valid(): void
    {
        $data = ContractSchema::fixture('notula_pdf_data.example.json');
        $data['verifikasi']['kode'] = 'kode-kecil';
        $data['meta']['tambahan'] = true;

        $errors = ContractSchema::errors(self::SKEMA, $data);

        $this->assertNotSame([], $errors);
        $this->assertStringContainsString('/verifikasi', implode("\n", $errors));
        $this->assertStringContainsString('/meta', implode("\n", $errors));
    }
}
