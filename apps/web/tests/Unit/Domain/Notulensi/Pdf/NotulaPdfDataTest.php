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

    /**
     * @return array<string, array{callable(array<string, mixed>): array<string, mixed>, string}>
     */
    public static function pelanggaranInvarian(): array
    {
        return [
            'jalannya rapat kosong' => [
                fn (array $d): array => ['jalannya_rapat' => []] + $d,
                'Jalannya rapat minimal berisi satu paragraf.',
            ],
            'tanpa tanda tangan' => [
                fn (array $d): array => ['tanda_tangan' => []] + $d,
                'Tanda tangan harus berjumlah satu atau dua.',
            ],
            'tiga tanda tangan' => [
                fn (array $d): array => ['tanda_tangan' => [...$d['tanda_tangan'], $d['tanda_tangan'][0]]] + $d,
                'Tanda tangan harus berjumlah satu atau dua.',
            ],
            'peran tidak dikenal' => [
                fn (array $d): array => ['tanda_tangan' => [['peran' => 'sekretaris'] + $d['tanda_tangan'][0]]] + $d,
                'Peran penanda tangan harus notulis atau pimpinan.',
            ],
            'tanpa notulis' => [
                fn (array $d): array => ['tanda_tangan' => [$d['tanda_tangan'][1]]] + $d,
                'Tanda tangan notulis wajib ada.',
            ],
        ];
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $ubah
     */
    #[DataProvider('pelanggaranInvarian')]
    public function test_konstruktor_menolak_data_yang_melanggar_invarian(callable $ubah, string $pesan): void
    {
        $data = $ubah(ContractSchema::fixture('notula_pdf_data.minimal.example.json'));

        // Skema juga menolak data ini, jadi DTO tidak lebih longgar dari kontrak.
        $this->assertNotSame([], ContractSchema::errors(self::SKEMA, $data));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($pesan);

        NotulaPdfData::fromArray($data);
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
