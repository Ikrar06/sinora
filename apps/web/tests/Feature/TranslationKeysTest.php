<?php

namespace Tests\Feature;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Teks antarmuka wajib berbahasa Indonesia (CLAUDE.md aturan 8, KNF-23;
 * audit issue #7, S-01). Setiap kunci literal di `__()`, `trans()`,
 * `trans_choice()`, `@lang`, dan atribut Livewire `#[Title()]` (diterjemahkan
 * di `partials/head`) pada view dan kode aplikasi harus punya terjemahan
 * `id`, baik di `lang/id.json` maupun `lang/id/*.php`.
 *
 * Batasan: kunci dinamis (`__($var)`) dan teks yang tidak dibungkus fungsi
 * terjemahan tidak tertangkap di sini; periksa lewat tampilan.
 */
class TranslationKeysTest extends TestCase
{
    private const POLA = '/(?<![\w>$:])(?:__|trans_choice|trans|@lang|#\[Title)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/';

    public function test_every_literal_translation_key_has_an_indonesian_translation(): void
    {
        $keys = $this->translationKeys();
        $this->assertNotEmpty($keys, 'Pemindai tidak menemukan kunci terjemahan sama sekali.');

        $missing = [];
        foreach ($keys as $key => $file) {
            if (! trans()->hasForLocale($key, 'id')) {
                $missing[] = "{$key}  ({$file})";
            }
        }

        $this->assertSame([], $missing, "Kunci tanpa terjemahan di lang/id.json atau lang/id/*.php:\n".implode("\n", $missing));
    }

    public function test_indonesian_json_translations_are_not_empty(): void
    {
        $translations = json_decode((string) file_get_contents(lang_path('id.json')), true, flags: JSON_THROW_ON_ERROR);

        $empty = array_keys(array_filter($translations, fn (mixed $value): bool => ! is_string($value) || trim($value) === ''));

        $this->assertSame([], $empty, 'Terjemahan kosong: '.implode(', ', $empty));
    }

    public function test_scanner_recognizes_supported_forms(): void
    {
        $source = <<<'PHP'
            {{ __('Satu') }} {{ __("Dua") }} @lang('Tiga') {{ trans('auth.failed') }}
            {{ trans_choice('Empat', 2) }} {{ __('It\'s') }} $this->__('Bukan') {{ __($dinamis) }}
            #[Title('Lima')]
            PHP;

        preg_match_all(self::POLA, $source, $matches, PREG_SET_ORDER);

        $this->assertSame(
            ['Satu', 'Dua', 'Tiga', 'auth.failed', 'Empat', "It's", 'Lima'],
            array_map($this->keyFromMatch(...), $matches),
        );
    }

    /**
     * @return array<string, string> kunci => berkas pertama yang memakainya
     */
    private function translationKeys(): array
    {
        $files = Finder::create()
            ->files()
            ->in([resource_path('views'), app_path()])
            ->name('*.php');

        $keys = [];
        foreach ($files as $file) {
            preg_match_all(self::POLA, $file->getContents(), $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $keys[$this->keyFromMatch($match)] ??= str_replace('\\', '/', $file->getRelativePathname());
            }
        }

        return $keys;
    }

    /**
     * @param  array<int, string>  $match
     */
    private function keyFromMatch(array $match): string
    {
        return stripslashes(($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? ''));
    }
}
