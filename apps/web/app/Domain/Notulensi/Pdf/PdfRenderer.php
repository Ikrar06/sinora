<?php

namespace App\Domain\Notulensi\Pdf;

/**
 * Merender data notula menjadi isi berkas PDF. Implementasi DomPDF ada di
 * luar domain (`App\Support\Pdf\DomPdfRenderer`) agar modul notulensi tidak
 * bergantung pada lapisan view (A6.9).
 */
interface PdfRenderer
{
    public function render(NotulaPdfData $data): string;
}
