<?php

namespace Tests\Support;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use RuntimeException;

/**
 * Membaca skema dan fixture dari `contracts/` di akar monorepo, lalu
 * memvalidasi data terhadap skema (JSON Schema 2020-12). Tes membangun
 * terhadap kontrak, bukan terhadap kode peran lain (CLAUDE.md aturan 2).
 */
final class ContractSchema
{
    public static function path(string $relative): string
    {
        // tests/Support -> tests -> apps/web -> apps -> akar repo
        $path = dirname(__DIR__, 4).'/contracts/'.$relative;

        if (! is_file($path)) {
            throw new RuntimeException("Berkas kontrak tidak ditemukan: {$path}");
        }

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    public static function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(self::path("fixtures/{$name}")), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Pesan galat validasi `$data` terhadap `schemas/{$schema}`; kosong bila valid.
     *
     * Data dikodekan ke JSON lalu dibaca ulang sebagai objek agar yang
     * divalidasi persis sama dengan yang akan dikirim atau diterima.
     *
     * @return list<string>
     */
    public static function errors(string $schema, mixed $data): array
    {
        $json = json_decode(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            flags: JSON_THROW_ON_ERROR,
        );

        $result = (new Validator)
            ->setMaxErrors(20)
            ->validate($json, (string) file_get_contents(self::path("schemas/{$schema}")));

        if ($result->isValid()) {
            return [];
        }

        $errors = [];
        foreach ((new ErrorFormatter)->format($result->error()) as $pointer => $messages) {
            foreach ($messages as $message) {
                $errors[] = "{$pointer}: {$message}";
            }
        }

        return $errors;
    }
}
