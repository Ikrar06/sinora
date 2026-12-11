<?php

namespace App\Livewire\Admin;

use App\Models\GlossaryTerm;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kelola glosarium istilah (UC-13, KF-13): tambah, ubah, hapus, impor dan ekspor CSV
 * berkolom `istilah,keterangan` (pemisah koma atau titik koma).
 */
class GlossaryIndex extends Component
{
    use WithFileUploads;
    use WithPagination;

    /** Batas panjang istilah dan keterangan; berlaku untuk form dan impor CSV. */
    public const TERM_MAX = 255;

    public const NOTE_MAX = 1000;

    #[Url]
    public string $search = '';

    public ?int $editingId = null;

    public string $term = '';

    public string $note = '';

    /** @var TemporaryUploadedFile|null */
    public $csv = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'term' => ['required', 'string', 'max:'.self::TERM_MAX, Rule::unique('glossary_terms', 'term')->ignore($this->editingId)],
            'note' => ['nullable', 'string', 'max:'.self::NOTE_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['term' => 'istilah', 'note' => 'keterangan', 'csv' => 'berkas CSV'];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['term.unique' => 'Istilah ini sudah ada di glosarium.'];
    }

    public function save(): void
    {
        $this->term = trim($this->term);
        $data = $this->validate();
        $data['note'] = trim((string) ($data['note'] ?? '')) !== '' ? trim((string) $data['note']) : null;

        if ($this->editingId !== null) {
            $item = GlossaryTerm::query()->findOrFail($this->editingId);
            $item->update($data);
            $this->logTerm($item, 'glossary_term_updated', 'Istilah glosarium diubah');
            Flux::toast(variant: 'success', text: 'Istilah diperbarui.');
        } else {
            $item = GlossaryTerm::query()->create($data);
            $this->logTerm($item, 'glossary_term_created', 'Istilah glosarium ditambahkan');
            Flux::toast(variant: 'success', text: 'Istilah ditambahkan.');
        }

        $this->cancel();
    }

    public function edit(int $id): void
    {
        $item = GlossaryTerm::query()->findOrFail($id);
        $this->editingId = $item->id;
        $this->term = $item->term;
        $this->note = (string) $item->note;
        $this->resetValidation();
    }

    public function cancel(): void
    {
        $this->reset('editingId', 'term', 'note');
        $this->resetValidation();
    }

    public function delete(int $id): void
    {
        $item = GlossaryTerm::query()->find($id);
        if ($item !== null) {
            $item->delete();
            $this->logTerm($item, 'glossary_term_deleted', 'Istilah glosarium dihapus');
        }
        if ($this->editingId === $id) {
            $this->cancel();
        }
        Flux::toast(variant: 'success', text: 'Istilah dihapus.');
    }

    public function import(): void
    {
        $this->validate(['csv' => ['required', 'file', 'mimes:csv,txt', 'max:1024']]);

        $rows = self::parseCsv((string) file_get_contents($this->csv->getRealPath()));
        $added = $updated = 0;
        foreach ($rows as [$term, $note]) {
            $existing = GlossaryTerm::query()->where('term', $term)->first();
            if ($existing !== null) {
                $existing->update(['note' => $note]);
                $updated++;
            } else {
                GlossaryTerm::query()->create(['term' => $term, 'note' => $note]);
                $added++;
            }
        }

        activity()
            ->event('glossary_imported')
            ->withProperties(['added' => $added, 'updated' => $updated])
            ->log('Glosarium diimpor dari CSV');

        $this->reset('csv');
        Flux::toast(variant: 'success', text: "Impor selesai: {$added} istilah baru, {$updated} diperbarui.");
    }

    /**
     * Baris `istilah,keterangan`; baris judul dan baris kosong dilewati. Dibaca per rekaman CSV,
     * bukan per baris teks, supaya keterangan berkutip yang memuat baris baru (sel Excel dengan
     * Alt+Enter, atau hasil ekspor) tetap utuh. Panjang mengikuti batas form.
     *
     * @return array<int, array{0: string, 1: string|null}>
     */
    public static function parseCsv(string $content): array
    {
        $content = trim(preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content);
        $firstLine = (preg_split('/\R/', $content, 2) ?: [''])[0];
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return [];
        }
        fwrite($stream, $content);
        rewind($stream);

        $rows = [];
        $isFirst = true;
        while (($cols = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $term = trim((string) ($cols[0] ?? ''));
            $header = $isFirst && in_array(mb_strtolower($term), ['istilah', 'term'], true);
            $isFirst = false;
            if ($term === '' || $header) {
                continue;
            }
            $note = trim((string) ($cols[1] ?? ''));
            $rows[$term] = [mb_substr($term, 0, self::TERM_MAX), $note !== '' ? mb_substr($note, 0, self::NOTE_MAX) : null];
        }
        fclose($stream);

        return array_values($rows);
    }

    private function logTerm(GlossaryTerm $item, string $event, string $description): void
    {
        activity()
            ->performedOn($item)
            ->event($event)
            ->withProperties(['term' => $item->term])
            ->log($description);
    }

    public function export(): StreamedResponse
    {
        activity()->event('glossary_exported')->log('Glosarium diekspor ke CSV');

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['istilah', 'keterangan'], ',', '"', '');
            GlossaryTerm::query()->orderBy('term')->each(function (GlossaryTerm $t) use ($out): void {
                fputcsv($out, [$t->term, (string) $t->note], ',', '"', '');
            });
            fclose($out);
        }, 'glosarium-sinora.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render(): View
    {
        $terms = GlossaryTerm::query()
            ->when($this->search !== '', fn (Builder $q) => $q->where('term', 'like', '%'.$this->search.'%')
                ->orWhere('note', 'like', '%'.$this->search.'%'))
            ->orderBy('term')
            ->paginate(20);

        return view('livewire.admin.glossary-index', ['terms' => $terms])->title('Glosarium Istilah');
    }
}
