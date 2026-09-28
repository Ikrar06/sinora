<?php

namespace App\Http\Controllers\Dev;

use App\Domain\Notulensi\Pdf\NotulaPdfData;
use App\Http\Controllers\Controller;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pratinjau templat PDF notula untuk pengembangan (ROLE_A_WEB.md A7 M0,
 * C7). Rutenya hanya didaftarkan saat APP_ENV=local.
 *
 * - `?varian=lengkap|minimal` memilih fixture kontrak lewat
 *   resources/views/pdf/_preview_data.php (milik C).
 * - `&html=1` menampilkan HTML templat tanpa DomPDF, untuk memeriksa CSS.
 */
class PdfPreviewController extends Controller
{
    private const VARIAN = ['lengkap', 'minimal'];

    public function __invoke(Request $request): Response
    {
        $varian = $request->query('varian', 'lengkap');

        abort_unless(is_string($varian) && in_array($varian, self::VARIAN, true), 404);

        /** @var callable(string): NotulaPdfData $buatData */
        $buatData = require resource_path('views/pdf/_preview_data.php');
        $data = ['doc' => $buatData($varian)];

        $view = (string) config('sinora.pdf_view');

        if ($request->boolean('html')) {
            return response()->view($view, $data);
        }

        return Pdf::loadView($view, $data)
            ->setPaper('a4')
            ->stream("pratinjau-notula-{$varian}.pdf");
    }
}
