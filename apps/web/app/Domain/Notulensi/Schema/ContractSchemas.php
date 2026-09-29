<?php

namespace App\Domain\Notulensi\Schema;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use RuntimeException;

/**
 * Memvalidasi data terhadap skema kontrak (JSON Schema 2020-12) saat web
 * berjalan. Skema dibaca dari salinan di `resources/contracts/schemas/`
 * karena `contracts/` tidak ikut dirilis; `ContractCopiesTest` menjaga salinan.
 */
final class ContractSchemas
{
    /**
     * Pesan galat `$data` terhadap `resources/contracts/schemas/{$schema}`; kosong bila valid.
     *
     * `$data` harus hasil `json_decode($json)` tanpa `true` (objek). Array dari
     * `json_decode(..., true)` mengubah objek kosong `{}` menjadi `[]`, padahal
     * skema mengizinkan objek kosong (mis. `timings_ms`), sehingga data yang
     * sah akan ditolak.
     *
     * @return list<string>
     *
     * @throws RuntimeException bila berkas skema tidak ada
     */
    public function errors(string $schema, mixed $data): array
    {
        $path = resource_path("contracts/schemas/{$schema}");

        if (! is_file($path)) {
            throw new RuntimeException("Skema kontrak tidak ditemukan: {$path}");
        }

        $result = (new Validator)
            ->setMaxErrors(20)
            ->validate($data, (string) file_get_contents($path));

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
