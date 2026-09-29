<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\Support\ContractSchema;
use Tests\TestCase;

/**
 * `contracts/` tidak ikut dirilis ke hosting, jadi berkas kontrak yang dipakai
 * web saat berjalan disalin ke `resources/contracts/` dengan susunan yang sama.
 * Tes ini gagal bila salinan tertinggal dari kontrak; ci-web juga berjalan saat
 * `contracts/**` berubah.
 */
class ContractCopiesTest extends TestCase
{
    public function test_web_copies_match_the_contracts(): void
    {
        $copies = File::allFiles(resource_path('contracts'));

        $this->assertNotEmpty($copies);

        foreach ($copies as $copy) {
            $relative = str_replace('\\', '/', $copy->getRelativePathname());

            $this->assertFileEquals(
                ContractSchema::path($relative),
                $copy->getPathname(),
                "resources/contracts/{$relative} berbeda dari contracts/{$relative}; salin ulang dari contracts/.",
            );
        }
    }
}
