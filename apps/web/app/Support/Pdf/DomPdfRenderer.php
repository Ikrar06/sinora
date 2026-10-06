<?php

namespace App\Support\Pdf;

use App\Domain\Notulensi\Pdf\NotulaPdfData;
use App\Domain\Notulensi\Pdf\PdfRenderer;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Templat `sinora.pdf_view` (milik C) dirender DomPDF pada kertas A4 (A6.8).
 */
final class DomPdfRenderer implements PdfRenderer
{
    public function render(NotulaPdfData $data): string
    {
        return Pdf::loadView((string) config('sinora.pdf_view'), ['doc' => $data])
            ->setPaper('a4')
            ->output();
    }
}
