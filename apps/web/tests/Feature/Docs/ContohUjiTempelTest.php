<?php

use App\Domain\Notulensi\Formatters\SigapTextFormatter;
use App\Domain\Notulensi\Formatters\SpeakerNames;

/*
 * Contoh teks uji tempel IS-14 (docs/mitra/contoh-uji-tempel-is14.md) harus sama persis dengan
 * keluaran formatter Salin Teks, supaya yang diuji mitra di SIGAP adalah teks yang sebenarnya.
 */

function contohUjiTempel(string $judul): string
{
    // Checkout Windows (core.autocrlf=true) memberi CRLF; formatter selalu menghasilkan LF.
    $doc = str_replace("\r\n", "\n", (string) file_get_contents(base_path('../../docs/mitra/contoh-uji-tempel-is14.md')));
    $bagian = (string) str($doc)->after("## {$judul}")->before('## ');
    preg_match('/```text\n(.*?)\n```/s', $bagian, $cocok);

    return $cocok[1] ?? '';
}

function narasiFixture(): array
{
    $hasil = json_decode((string) file_get_contents(base_path('../../contracts/fixtures/ai_result.example.json')), true);

    return array_column($hasil['narrative'], 'text');
}

function pembicaraContoh(): SpeakerNames
{
    return new SpeakerNames(['SPK_1' => 'Kepala Bidang', 'SPK_2' => 'Bapak Andi', 'SPK_3' => 'Ibu Rina']);
}

it('memuat format bernomor yang sama dengan Salin Teks', function () {
    expect(contohUjiTempel('Format A'))
        ->not->toBe('')
        ->toBe(SigapTextFormatter::format(narasiFixture(), pembicaraContoh()));
});

it('memuat format tanpa nomor yang sama dengan formatter', function () {
    expect(contohUjiTempel('Format B'))
        ->not->toBe('')
        ->toBe(SigapTextFormatter::format(narasiFixture(), pembicaraContoh(), numbered: false));
});

it('tidak menyisakan label pembicara mentah', function () {
    expect(contohUjiTempel('Format A').contohUjiTempel('Format B'))->not->toContain('SPK_');
});
