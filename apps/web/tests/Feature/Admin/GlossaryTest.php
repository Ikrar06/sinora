<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Livewire\Admin\GlossaryIndex;
use App\Models\GlossaryTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Glosarium istilah (UC-13, KF-13).
 */
class GlossaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
    }

    public function test_only_admin_can_open_glossary(): void
    {
        $this->get('/admin/glossary')->assertOk()->assertSee('Glosarium Istilah');

        $this->actingAs(User::factory()->role(UserRole::Pimpinan)->create())->get('/admin/glossary')->assertForbidden();
    }

    public function test_term_can_be_added_edited_and_deleted(): void
    {
        $component = Livewire::test(GlossaryIndex::class)
            ->set('term', '  Brida ')
            ->set('note', 'Badan Riset dan Inovasi Daerah')
            ->call('save')
            ->assertHasNoErrors();

        $term = GlossaryTerm::query()->where('term', 'Brida')->firstOrFail();
        $this->assertSame('Badan Riset dan Inovasi Daerah', $term->note);

        $component->call('edit', $term->id)
            ->assertSet('term', 'Brida')
            ->set('note', '')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertNull($term->refresh()->note);

        $component->call('delete', $term->id);
        $this->assertDatabaseMissing('glossary_terms', ['id' => $term->id]);
    }

    public function test_duplicate_term_is_rejected(): void
    {
        GlossaryTerm::query()->create(['term' => 'SIGAP']);

        Livewire::test(GlossaryIndex::class)
            ->set('term', 'SIGAP')
            ->call('save')
            ->assertHasErrors(['term' => 'unique']);
    }

    public function test_csv_import_adds_and_updates_terms(): void
    {
        GlossaryTerm::query()->create(['term' => 'OPD', 'note' => 'lama']);
        $csv = "\xEF\xBB\xBFistilah;keterangan\nOPD;Organisasi Perangkat Daerah\n\"IGA\";\"Innovative Government Award, penilaian inovasi\"\nRKPD;\n";

        Livewire::test(GlossaryIndex::class)
            ->set('csv', UploadedFile::fake()->createWithContent('glosarium.csv', $csv))
            ->call('import')
            ->assertHasNoErrors();

        $this->assertSame('Organisasi Perangkat Daerah', GlossaryTerm::query()->where('term', 'OPD')->value('note'));
        $this->assertSame('Innovative Government Award, penilaian inovasi', GlossaryTerm::query()->where('term', 'IGA')->value('note'));
        $this->assertNull(GlossaryTerm::query()->where('term', 'RKPD')->value('note'));
        $this->assertSame(3, GlossaryTerm::query()->count());
    }

    public function test_csv_parser_handles_comma_quotes_and_header(): void
    {
        $rows = GlossaryIndex::parseCsv("istilah,keterangan\nBrida,\"Badan Riset, Makassar\"\n\nSIGAP,\nBrida,duplikat terakhir menang\n");

        $this->assertSame([['Brida', 'duplikat terakhir menang'], ['SIGAP', null]], $rows);
    }

    public function test_csv_parser_keeps_quoted_multiline_notes(): void
    {
        // Sel Excel dengan Alt+Enter: keterangan berkutip berisi baris baru (LF dan CRLF).
        $rows = GlossaryIndex::parseCsv("istilah;keterangan\r\nIGA;\"Innovative Government Award\r\npenilaian inovasi\"\r\nOPD;\"baris satu\nbaris dua\"\r\nRKPD;\r\n");

        $this->assertSame([
            ['IGA', "Innovative Government Award\r\npenilaian inovasi"],
            ['OPD', "baris satu\nbaris dua"],
            ['RKPD', null],
        ], $rows);
    }

    public function test_exported_csv_imports_back_unchanged(): void
    {
        $terms = [['Brida', "Badan Riset dan Inovasi Daerah\nKota Makassar"], ['SIGAP', ''], ['"Sapa"', 'kutip, koma; titik koma']];

        // Format sama dengan export(): BOM, fputcsv dengan koma.
        $out = fopen('php://temp', 'r+');
        $this->assertNotFalse($out);
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['istilah', 'keterangan'], ',', '"', '');
        foreach ($terms as $row) {
            fputcsv($out, $row, ',', '"', '');
        }
        rewind($out);

        $this->assertSame([
            ['Brida', "Badan Riset dan Inovasi Daerah\nKota Makassar"],
            ['SIGAP', null],
            ['"Sapa"', 'kutip, koma; titik koma'],
        ], GlossaryIndex::parseCsv((string) stream_get_contents($out)));
    }

    public function test_csv_import_applies_form_length_limits(): void
    {
        $rows = GlossaryIndex::parseCsv('Brida,'.str_repeat('é', GlossaryIndex::NOTE_MAX + 50)."\n".str_repeat('x', GlossaryIndex::TERM_MAX + 5).",panjang\n");

        $this->assertSame(GlossaryIndex::NOTE_MAX, mb_strlen((string) $rows[0][1]));
        $this->assertSame(GlossaryIndex::TERM_MAX, mb_strlen($rows[1][0]));
    }

    public function test_export_returns_csv_with_header(): void
    {
        GlossaryTerm::query()->create(['term' => 'Brida', 'note' => 'Badan Riset, Makassar']);

        $response = Livewire::test(GlossaryIndex::class)->call('export');

        $response->assertFileDownloaded('glosarium-sinora.csv');
    }

    public function test_terms_are_exposed_in_ai_job_shape(): void
    {
        GlossaryTerm::query()->create(['term' => 'SIGAP']);
        GlossaryTerm::query()->create(['term' => 'Brida', 'note' => 'Badan Riset dan Inovasi Daerah']);

        $this->assertSame([
            ['term' => 'Brida', 'note' => 'Badan Riset dan Inovasi Daerah'],
            ['term' => 'SIGAP', 'note' => null],
        ], GlossaryTerm::forAiJob());
    }
}
