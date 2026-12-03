<?php

namespace Tests\Feature\Database;

use App\Models\GlossaryTerm;
use Database\Seeders\GlossarySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Glosarium istilah Brida dan Pemkot Makassar: dikirim ke AI tiap job (GlossaryTerm::forAiJob).
 */
class GlossarySeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_mengisi_glosarium_dan_aman_dijalankan_ulang(): void
    {
        $this->seed(GlossarySeeder::class);
        $this->seed(GlossarySeeder::class);

        $this->assertSame(count(GlossarySeeder::TERMS), GlossaryTerm::query()->count());
        $this->assertDatabaseHas('glossary_terms', ['term' => 'Brida']);
        $this->assertDatabaseHas('glossary_terms', ['term' => 'Panakkukang']);
        $this->assertCount(count(GlossarySeeder::TERMS), GlossaryTerm::forAiJob());
    }

    public function test_istilah_dan_catatan_buatan_admin_tidak_ditimpa(): void
    {
        GlossaryTerm::query()->create(['term' => 'Brida', 'note' => 'catatan admin']);

        $this->seed(GlossarySeeder::class);

        $this->assertSame('catatan admin', GlossaryTerm::query()->where('term', 'Brida')->value('note'));
    }

    public function test_istilah_unik_tanpa_spasi_berlebih_dan_tanpa_istilah_yang_merusak_kata_umum(): void
    {
        $terms = array_column(GlossarySeeder::TERMS, 0);

        $this->assertSame($terms, array_values(array_unique($terms)));
        foreach (GlossarySeeder::TERMS as [$term, $note]) {
            $this->assertSame(trim($term), $term);
            $this->assertNotSame('', $note);
            $this->assertLessThanOrEqual(255, mb_strlen($term));
        }
        // "Perda" mengubah "per dua tahun"; "Lontara+" mengubah kata "lontara" (uji 4 Des 2026).
        $this->assertNotContains('Perda', $terms);
        $this->assertNotContains('Lontara+', $terms);
    }
}
