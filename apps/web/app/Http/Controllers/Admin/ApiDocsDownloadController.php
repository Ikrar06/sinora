<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiDocumentation;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unduh spesifikasi OpenAPI atau koleksi Postman dari halaman Dokumentasi API,
 * dengan alamat contoh diganti alamat SINORA ini agar bisa langsung dipakai.
 */
class ApiDocsDownloadController extends Controller
{
    public function __invoke(string $file): Response
    {
        abort_unless(array_key_exists($file, ApiDocumentation::DOWNLOADS), 404);

        return response(ApiDocumentation::download($file, url('/')), 200, [
            'Content-Type' => ApiDocumentation::DOWNLOADS[$file].'; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="sinora-'.$file.'"',
        ]);
    }
}
