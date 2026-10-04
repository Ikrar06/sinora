<?php

namespace Tests\Feature\Editor;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\CreatesImportedMeeting;
use Tests\TestCase;

/**
 * Livewire menyisipkan `wire:id` dan `wire:snapshot` ke tag HTML pertama
 * view komponen. Bila tag pertama `<style>` atau `<script>`, atribut itu
 * menempel di sana dan semua `wire:click` di elemen akar tidak terhubung:
 * klik tidak mengirim permintaan, tanpa galat di konsol, dan `Livewire::test`
 * tetap lolos. Tes ini menjaga agar elemen akar selalu tag pertama.
 */
class LivewireRootElementTest extends TestCase
{
    use CreatesImportedMeeting;
    use RefreshDatabase;

    public function test_editor_and_transcript_actions_live_inside_a_livewire_root(): void
    {
        $meeting = $this->importedMeeting();

        $html = $this->actingAs($meeting->secretary)
            ->get(route('meetings.editor', $meeting))
            ->assertOk()
            ->getContent();

        $xpath = $this->xpath((string) $html);
        $roots = $xpath->query('//*[@*[name()="wire:id"]]');

        $this->assertNotFalse($roots);
        $this->assertGreaterThanOrEqual(2, $roots->length, 'Editor dan panel transkrip harus punya elemen akar ber-wire:id.');

        foreach ($roots as $root) {
            $this->assertInstanceOf(DOMElement::class, $root);
            $this->assertNotContains($root->tagName, ['style', 'script'], 'wire:id menempel di <'.$root->tagName.'>, bukan di elemen akar.');
        }

        // Tombol aksi editor dan daftar segmen transkrip berada di dalam elemen akar komponennya.
        $this->assertWiredInsideRoot($xpath, '//*[@*[name()="wire:click"][starts-with(., "startNew(")]]', 'Tambah paragraf');
        $this->assertWiredInsideRoot($xpath, '//*[@*[name()="wire:click"][. = "confirmAll"]]', 'Konfirmasi Semua');
        $this->assertWiredInsideRoot($xpath, '//li[starts-with(@id, "segmen-")]', 'segmen transkrip');
    }

    public function test_livewire_views_do_not_start_with_style_or_script(): void
    {
        $offenders = [];

        foreach (File::allFiles(resource_path('views/livewire')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            // Buang komentar Blade dan direktif tanpa keluaran HTML sebelum mencari tag pertama.
            $source = (string) preg_replace('/\{\{--.*?--\}\}/s', '', $file->getContents());

            if (preg_match('/<([a-zA-Z][\w:.-]*)/', $source, $match) === 1
                && in_array(strtolower($match[1]), ['style', 'script'], true)) {
                $offenders[] = str_replace('\\', '/', $file->getRelativePathname());
            }
        }

        $this->assertSame([], $offenders, 'View Livewire wajib diawali elemen akar; pindahkan <style>/<script> ke dalamnya.');
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    private function assertWiredInsideRoot(DOMXPath $xpath, string $query, string $label): void
    {
        $nodes = $xpath->query($query);

        $this->assertNotFalse($nodes);
        $this->assertGreaterThan(0, $nodes->length, "Elemen {$label} tidak ditemukan.");

        foreach ($nodes as $node) {
            $root = $xpath->query('ancestor::*[@*[name()="wire:id"]]', $node);
            $this->assertNotFalse($root);
            $this->assertGreaterThan(0, $root->length, "Elemen {$label} tidak berada di dalam elemen akar ber-wire:id.");
        }
    }
}
