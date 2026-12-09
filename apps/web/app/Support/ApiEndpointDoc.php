<?php

namespace App\Support;

use ReflectionMethod;

/**
 * Satu endpoint di halaman Dokumentasi API, dibaca dari anotasi Scribe di metode
 * `__invoke` controller-nya. Sumbernya sama dengan `docs/api/` (`composer docs:api`).
 */
final class ApiEndpointDoc
{
    private string $doc;

    /**
     * @param  class-string  $controller
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly string $controller,
        public readonly string $ability,
    ) {
        $this->doc = (string) (new ReflectionMethod($controller, '__invoke'))->getDocComment();
    }

    /** Jangkar di halaman, misalnya `get-api-v1-meetings-meeting_id-minutes`. */
    public function anchor(): string
    {
        return strtolower($this->method).'-'.trim((string) preg_replace('/[^a-z0-9_]+/', '-', strtolower($this->path)), '-');
    }

    /** Dokblok mentah, untuk tes yang memeriksa contoh terhadap respons sungguhan. */
    public function docComment(): string
    {
        return $this->doc;
    }

    /**
     * Baris docblock tanpa penanda komentar.
     *
     * @return list<string>
     */
    private function lines(): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $this->doc) ?: [] as $line) {
            $lines[] = rtrim((string) preg_replace('/^\s*(\/\*\*|\*\/|\*)\s?/', '', $line));
        }

        return $lines;
    }

    public function summary(): string
    {
        foreach ($this->lines() as $line) {
            if ($line !== '') {
                return $line;
            }
        }

        return '';
    }

    /** Paragraf penjelasan setelah judul, sebelum tag pertama. */
    public function description(): string
    {
        $body = [];
        $started = false;
        foreach ($this->lines() as $line) {
            if (str_starts_with($line, '@')) {
                break;
            }
            if (! $started) {
                $started = $line !== '';

                continue;
            }
            $body[] = $line;
        }

        return trim((string) preg_replace('/\s+/', ' ', implode(' ', $body)));
    }

    /**
     * Parameter alamat, kueri, atau isi permintaan.
     *
     * @param  'url'|'query'|'body'  $kind
     * @return list<array{name: string, type: string, required: bool, description: string, example: string|null}>
     */
    public function params(string $kind): array
    {
        preg_match_all('/@'.$kind.'Param (\S+) (\S+)( required)? (.*?)(?: Example: (.*))?$/m', $this->doc, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m): array => [
            'name' => $m[1],
            'type' => $m[2],
            'required' => $m[3] !== '',
            'description' => trim($m[4]),
            'example' => isset($m[5]) ? trim($m[5]) : null,
        ], $matches);
    }

    /**
     * Isi contoh permintaan dari contoh `@bodyParam`, dengan tipe yang benar.
     *
     * @return array<string, mixed>
     */
    public function exampleBody(): array
    {
        $body = [];
        foreach ($this->params('body') as $param) {
            if ($param['example'] === null) {
                continue;
            }
            $body[$param['name']] = match (true) {
                str_ends_with($param['type'], '[]') => json_decode($param['example'], true),
                $param['type'] === 'boolean' => $param['example'] === 'true',
                $param['type'] === 'integer' => (int) $param['example'],
                default => $param['example'],
            };
        }

        return $body;
    }

    /**
     * Contoh parameter kueri yang dipakai di contoh permintaan (hanya yang umum dipakai).
     *
     * @param  list<string>  $names
     * @return array<string, string>
     */
    public function exampleQuery(array $names): array
    {
        $query = [];
        foreach ($this->params('query') as $param) {
            if (in_array($param['name'], $names, true) && $param['example'] !== null) {
                $query[$param['name']] = $param['example'];
            }
        }

        return $query;
    }

    /**
     * @return list<array{status: int, scenario: string, body: array<mixed>}>
     */
    public function responses(): array
    {
        preg_match_all('/@response (\d{3}) scenario="([^"]*)" (\{.*\})\s*$/m', $this->doc, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m): array => [
            'status' => (int) $m[1],
            'scenario' => $m[2],
            'body' => (array) json_decode($m[3], true, flags: JSON_THROW_ON_ERROR),
        ], $matches);
    }

    /**
     * Contoh respons berhasil pertama (200 atau 201) yang berisi data; `null` untuk respons berkas.
     *
     * @return array{status: int, body: array<mixed>}|null
     */
    public function successExample(): ?array
    {
        foreach ($this->responses() as $response) {
            if ($response['status'] < 300 && $response['body'] !== []) {
                return ['status' => $response['status'], 'body' => $response['body']];
            }
        }

        return null;
    }

    /**
     * @return list<array{name: string, type: string, description: string}>
     */
    public function fields(): array
    {
        preg_match_all('/@responseField (\S+) (\S+) (.*)$/m', $this->doc, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m): array => [
            'name' => $m[1],
            'type' => $m[2],
            'description' => trim($m[3]),
        ], $matches);
    }
}
