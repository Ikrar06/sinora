<?php

namespace Tests\Feature\Pdf;

use App\Domain\Notulensi\Pdf\NotulaPdfData;
use Tests\TestCase;

/**
 * Templat pdf.notula (KF-15, C7) terhadap kedua fixture NotulaPdfData 2.0.
 * Render HTML diuji selalu; render PDF DomPDF diuji bila paket sudah terpasang.
 */
class NotulaTemplateTest extends TestCase
{
    private function fixture(string $name): NotulaPdfData
    {
        // tests/Feature/Pdf -> tests/Feature -> tests -> apps/web -> apps -> akar repo
        $path = dirname(__DIR__, 5).'/contracts/fixtures/'.$name;
        $this->assertFileExists($path);

        return NotulaPdfData::fromArray(json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));
    }

    private function html(NotulaPdfData $doc): string
    {
        return view('pdf.notula', ['doc' => $doc])->render();
    }

    public function test_full_fixture_renders_all_sections_in_order(): void
    {
        $doc = $this->fixture('notula_pdf_data.example.json');
        $html = $this->html($doc);

        $urutan = ['PEMERINTAH KOTA MAKASSAR', 'NOTULA RAPAT', 'A. KEGIATAN RAPAT', 'Hari / Tanggal', 'Acara / Pembahasan',
            'Pimpinan Rapat', 'Peserta Rapat', 'B. PELAKSANAAN KEGIATAN', 'Tindak lanjut:', 'Makassar, 21 September 2026', 'Notulis Kegiatan,'];
        $posisi = array_map(fn (string $t): int|false => mb_strpos($html, $t), $urutan);
        $this->assertNotContains(false, $posisi, 'Ada bagian yang tidak muncul.');
        $this->assertSame($posisi, collect($posisi)->sort()->values()->all(), 'Urutan bagian tidak sesuai halaman notula SIGAP.');

        foreach ($doc->jalannya_rapat as $i => $paragraf) {
            $this->assertStringContainsString('>'.($i + 1).'.</td>', $html);
            $this->assertStringContainsString(e($paragraf), $html);
        }
        foreach ((array) $doc->tindak_lanjut as $butir) {
            $this->assertStringContainsString(e($butir['teks']), $html);
        }

        $this->assertStringContainsString($doc->meta['id_dokumen'], $html);
        $this->assertStringContainsString('Kode QR verifikasi', $html);
        $this->assertStringContainsString((string) $doc->verifikasi['url'], $html);
    }

    public function test_minimal_fixture_without_qr_or_follow_up_and_with_chair_signature(): void
    {
        $doc = $this->fixture('notula_pdf_data.minimal.example.json');
        $html = $this->html($doc);

        $this->assertStringNotContainsString('Kode QR verifikasi', $html);
        $this->assertStringNotContainsString('Tindak lanjut:', $html);
        $this->assertStringNotContainsString('Logo pemerintah kota', $html, 'Logo kiri null tidak boleh dirender.');
        $this->assertStringContainsString('Pimpinan Rapat,', $html);
        $this->assertStringContainsString('NIP 19800101 200501 1 001', $html);
        // Pimpinan dan peserta null ditampilkan sebagai tanda hubung.
        $this->assertMatchesRegularExpression('/Peserta Rapat<\/td>\s*<td class="titik">:<\/td>\s*<td>-<\/td>/', $html);
    }

    public function test_template_is_dompdf_compatible_and_does_not_imitate_sigap_badge(): void
    {
        $source = (string) file_get_contents(resource_path('views/pdf/notula.blade.php'));
        $html = $this->html($this->fixture('notula_pdf_data.example.json'));

        $this->assertDoesNotMatchRegularExpression('/display\s*:\s*(flex|grid)/i', $source);
        $this->assertStringNotContainsString('SIGAP NOTULENSI', $html);
        preg_match_all('/<img[^>]+src="([^"]+)"/', $html, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $src) {
            $this->assertStringStartsWith('data:image/', $src, 'Semua gambar wajib data URI (tanpa aset eksternal).');
        }
    }

    public function test_preview_data_file_returns_both_variants(): void
    {
        $factory = require resource_path('views/pdf/_preview_data.php');

        $this->assertSame('NTL-000001', $factory()->meta['id_dokumen']);
        $this->assertSame('NTL-000002', $factory('minimal')->meta['id_dokumen']);
    }

    public function test_dompdf_renders_searchable_pdf_when_installed(): void
    {
        if (! app()->bound('dompdf.wrapper')) {
            $this->markTestSkipped('barryvdh/laravel-dompdf belum terpasang (dipasang A).');
        }

        /** @var string $pdf */
        $pdf = app('dompdf.wrapper')
            ->loadView('pdf.notula', ['doc' => $this->fixture('notula_pdf_data.example.json')])
            ->setPaper('a4')
            ->output();

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(5000, strlen($pdf));
    }
}
