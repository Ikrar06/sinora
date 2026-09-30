<?php

namespace App\Livewire\Admin;

use App\Support\Settings;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Pengaturan instansi, kop, penanda tangan bawaan, dan retensi audio (UC-13, KF-20, KNF-07, B6.6).
 * Logo disimpan di disk `local` (storage/app/private) dan ditanam di PDF sebagai data URI.
 */
class SettingsForm extends Component
{
    use WithFileUploads;

    public const LOGO_DIR = 'branding';

    public string $nama = '';

    public string $alamat = '';

    public string $kopBaris = '';

    public bool $pimpinanBawaan = false;

    public string $retensiAudioHari = '';

    /** @var TemporaryUploadedFile|null */
    public $logoKiri = null;

    /** @var TemporaryUploadedFile|null */
    public $logoKanan = null;

    public function mount(): void
    {
        $this->nama = (string) Settings::get('instansi.nama', '');
        $this->alamat = (string) Settings::get('instansi.alamat', '');
        /** @var array<int, string> $kop */
        $kop = (array) Settings::get('instansi.kop_baris', []);
        $this->kopBaris = implode("\n", $kop);
        $this->pimpinanBawaan = in_array('pimpinan', (array) Settings::get('penandatangan.default', ['notulis']), true);
        $retensi = Settings::get('retensi.audio_hari');
        $this->retensiAudioHari = $retensi === null ? '' : (string) $retensi;
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:255'],
            'alamat' => ['nullable', 'string', 'max:500'],
            'kopBaris' => ['required', 'string', 'max:1000'],
            'retensiAudioHari' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'logoKiri' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
            'logoKanan' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'nama' => 'nama instansi',
            'alamat' => 'alamat',
            'kopBaris' => 'baris kop',
            'retensiAudioHari' => 'masa simpan audio',
            'logoKiri' => 'logo kiri',
            'logoKanan' => 'logo kanan',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'logoKiri.mimes' => 'Logo harus berformat PNG atau JPEG.',
            'logoKanan.mimes' => 'Logo harus berformat PNG atau JPEG.',
            'logoKiri.max' => 'Ukuran logo paling besar 1 MB.',
            'logoKanan.max' => 'Ukuran logo paling besar 1 MB.',
        ];
    }

    public function save(): void
    {
        $this->validate();

        $kop = array_values(array_filter(array_map('trim', preg_split('/\R/', $this->kopBaris) ?: []), fn (string $l): bool => $l !== ''));
        $before = Settings::all();

        Settings::set('instansi.nama', trim($this->nama));
        Settings::set('instansi.alamat', trim($this->alamat));
        Settings::set('instansi.kop_baris', $kop);
        Settings::set('penandatangan.default', $this->pimpinanBawaan ? ['notulis', 'pimpinan'] : ['notulis']);
        Settings::set('retensi.audio_hari', $this->retensiAudioHari === '' ? null : (int) $this->retensiAudioHari);

        foreach (['logoKiri' => 'instansi.logo_kiri_path', 'logoKanan' => 'instansi.logo_kanan_path'] as $field => $key) {
            $file = $this->{$field};
            if ($file instanceof TemporaryUploadedFile) {
                $name = ($field === 'logoKiri' ? 'logo-kiri.' : 'logo-kanan.').$file->guessExtension();
                $old = Settings::get($key);
                $path = $file->storeAs(self::LOGO_DIR, $name, 'local');
                if (is_string($old) && $old !== $path) {
                    Storage::disk('local')->delete($old);
                }
                Settings::set($key, $path);
            }
        }

        $after = Settings::all();
        $changed = array_values(array_filter(array_keys($after), fn (string $k): bool => ($before[$k] ?? null) !== $after[$k]));
        if ($changed !== []) {
            activity()
                ->event('settings_updated')
                ->withProperties(['keys' => $changed])
                ->log('Pengaturan aplikasi diubah');
        }

        $this->reset('logoKiri', 'logoKanan');
        Flux::toast(variant: 'success', text: 'Pengaturan disimpan.');
    }

    public function removeLogo(string $side): void
    {
        $key = $side === 'kiri' ? 'instansi.logo_kiri_path' : 'instansi.logo_kanan_path';
        $old = Settings::get($key);
        if (is_string($old)) {
            Storage::disk('local')->delete($old);
        }
        Settings::set($key, null);
        activity()
            ->event('settings_logo_removed')
            ->withProperties(['keys' => [$key]])
            ->log('Logo instansi dihapus');
        Flux::toast(variant: 'success', text: 'Logo dihapus.');
    }

    /**
     * Pratinjau logo tersimpan sebagai data URI (berkas di disk privat, tanpa URL publik).
     */
    public function logoPreview(string $key): ?string
    {
        $path = Settings::get($key);
        if (! is_string($path) || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('local')->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk('local')->get($path));
    }

    public function render(): View
    {
        return view('livewire.admin.settings-form')->title('Pengaturan Aplikasi');
    }
}
