<?php

namespace App\Domain\Notulensi\Exceptions;

use RuntimeException;

/**
 * AiResult ditolak: JSON rusak, melanggar skema (masalah berawalan `skema: `),
 * atau tidak konsisten: rujukan rusak, id tidak berurutan, atau milik
 * rapat/job lain. Seluruh hasil ditolak dan tidak ada yang disimpan; pemanggil
 * menandai job gagal (`LLM_INVALID_OUTPUT`, ROLE_A_WEB.md A6.3).
 */
final class InvalidAiResult extends RuntimeException
{
    /**
     * @param  list<string>  $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct('Hasil AI tidak valid: '.implode('; ', $problems));
    }
}
