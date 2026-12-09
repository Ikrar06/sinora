<?php

namespace App\Livewire\Admin;

use App\Http\Controllers\Api\MeetingIndexController;
use App\Http\Controllers\Api\MeetingMinutesController;
use App\Http\Controllers\Api\MeetingPdfController;
use App\Http\Controllers\Api\MeetingShowController;
use App\Http\Controllers\Api\MeetingStoreController;
use App\Models\Meeting;
use App\Support\ApiDocumentation;
use App\Support\ApiEndpointDoc;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Dokumentasi API di dalam aplikasi (KF-17): cara memakai API dengan alamat SINORA ini.
 * Endpoint, parameter, kolom, dan kode status dibaca dari anotasi controller lewat
 * `ApiDocumentation`, sama dengan `docs/api/`; contoh permintaan memakai rapat sungguhan.
 */
class ApiDocs extends Component
{
    public function render(ApiDocumentation $docs): View
    {
        // Contoh memakai rapat sungguhan bila ada (utamakan yang sudah terbit) agar bisa langsung dicoba.
        $meetingId = (string) (Meeting::query()->whereHas('publishedDocuments')->latest('date')->value('id')
            ?? Meeting::query()->latest('date')->value('id')
            ?? $docs->endpoint(MeetingMinutesController::class)->params('url')[0]['example']
            ?? '');

        $baseUrl = rtrim(url('/'), '/');
        $endpoints = array_map(fn (ApiEndpointDoc $endpoint): array => [
            'doc' => $endpoint,
            'examples' => $this->examples($endpoint, $baseUrl, $meetingId),
        ], $docs->endpoints());

        return view('livewire.admin.api-docs', [
            'baseUrl' => $baseUrl,
            'endpoints' => $endpoints,
        ])->title('Dokumentasi API');
    }

    /**
     * Contoh `curl` dan PHP (Laravel) untuk satu endpoint.
     *
     * @return array{curl: string, php: string}
     */
    private function examples(ApiEndpointDoc $endpoint, string $baseUrl, string $meetingId): array
    {
        $url = $baseUrl.str_replace(['{meeting_id}', '{id}'], $meetingId, $endpoint->path);
        if ($endpoint->controller === MeetingIndexController::class) {
            $query = $endpoint->exampleQuery(['status', 'per_halaman']);
            $url .= '?'.implode('&', array_map(fn (string $k, string $v): string => $k.'='.$v, array_keys($query), $query));
        }

        $auth = "curl -H \"Authorization: Bearer TOKEN_ANDA\" \\\n";
        $client = "Http::withToken(env('SINORA_TOKEN'))";

        return match ($endpoint->controller) {
            MeetingStoreController::class => [
                'curl' => $auth."     -H \"Accept: application/json\" \\\n     -H \"Content-Type: application/json\" \\\n     -X POST {$url} \\\n     -d '"
                    .str_replace("'", "'\\''", ApiDocumentation::prettyJson($endpoint->exampleBody()))."'",
                'php' => "\$respons = {$client}\n    ->acceptJson()\n    ->post('{$url}', ".ApiDocumentation::phpArray($endpoint->exampleBody(), 2).");\n\n"
                    ."\$meetingId = \$respons->json('meeting_id'); // simpan untuk mengambil notula nanti",
            ],
            MeetingPdfController::class => [
                'curl' => $auth."     -o notula.pdf -D - \\\n     {$url}",
                'php' => "\$respons = {$client}->get('{$url}');\n\n"
                    ."file_put_contents('notula.pdf', \$respons->body());\n"
                    ."\$cocok = hash('sha256', \$respons->body()) === \$respons->header('X-Sinora-Sha256');",
            ],
            default => [
                'curl' => $auth."     -H \"Accept: application/json\" \\\n     \"{$url}\"",
                'php' => "\$respons = {$client}\n    ->acceptJson()\n    ->get('{$url}');\n\n".match ($endpoint->controller) {
                    MeetingIndexController::class => "foreach (\$respons->json('data') as \$rapat) {\n    // \$rapat['meeting_id'], \$rapat['notula']['tersedia'], ...\n}",
                    MeetingShowController::class => "\$siap = \$respons->json('notula.tersedia');",
                    default => "\$teks = \$respons->json('jalannya_rapat.teks');",
                },
            ],
        };
    }
}
