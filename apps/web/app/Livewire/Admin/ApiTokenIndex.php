<?php

namespace App\Livewire\Admin;

use App\Http\Controllers\Api\MeetingStoreController;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Kelola token API (KF-17, KNF-09, ROLE_C_PLATFORM.md C6): buat token Sanctum dengan
 * kemampuan `minutes:read` (baca) dan opsional `meetings:write` (buat, ubah, dan hapus rapat
 * yang belum direkam), tampilkan nilainya sekali, dan cabut token. Token milik akun yang
 * dinonaktifkan dicabut saat penonaktifan (UserIndex); yang tersisa dari sebelumnya ditandai.
 */
class ApiTokenIndex extends Component
{
    use WithPagination;

    /** Kemampuan dasar setiap token: membaca rapat dan notula. */
    public const ABILITY = 'minutes:read';

    /** Kemampuan tambahan opsional: membuat, mengubah, dan menghapus rapat lewat API (`POST`, `PATCH`, `DELETE /api/v1/meetings`). */
    public const WRITE_ABILITY = MeetingStoreController::ABILITY;

    /** Pilihan masa berlaku dalam hari; '' = tanpa batas. */
    public const EXPIRY_OPTIONS = ['30', '90', '365', ''];

    public string $name = '';

    public string $expiresInDays = '365';

    /** Token juga boleh membuat, mengubah, dan menghapus rapat (misalnya dari undangan SIGAP). */
    public bool $canCreateMeetings = false;

    /** Nilai token yang baru dibuat; hanya ditampilkan sekali lalu dibuang. */
    public ?string $plainToken = null;

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'expiresInDays' => ['in:'.implode(',', self::EXPIRY_OPTIONS)],
            'canCreateMeetings' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['name' => 'nama token', 'expiresInDays' => 'masa berlaku'];
    }

    public function create(): void
    {
        $this->name = trim($this->name);
        $this->validate();

        /** @var User $admin */
        $admin = auth()->user();
        $expiresAt = $this->expiresInDays !== '' ? now()->addDays((int) $this->expiresInDays) : null;
        $abilities = $this->canCreateMeetings ? [self::ABILITY, self::WRITE_ABILITY] : [self::ABILITY];
        $token = $admin->createToken($this->name, $abilities, $expiresAt);

        activity()
            ->performedOn($token->accessToken)
            ->event('api_token_created')
            ->withProperties([
                'name' => $this->name,
                'abilities' => $abilities,
                'expires_at' => $expiresAt?->toIso8601String(),
            ])
            ->log('Token API dibuat');

        $this->plainToken = $token->plainTextToken;
        $this->reset('name', 'expiresInDays', 'canCreateMeetings');
        $this->resetPage();
    }

    public function dismissToken(): void
    {
        $this->plainToken = null;
    }

    public function revoke(int $id): void
    {
        $token = PersonalAccessToken::query()->find($id);
        if ($token !== null) {
            $token->delete();
            activity()
                ->performedOn($token)
                ->event('api_token_revoked')
                ->withProperties(['name' => $token->name])
                ->log('Token API dicabut');
        }
        Flux::toast(variant: 'success', text: 'Token dicabut dan tidak dapat dipakai lagi.');
    }

    public function render(): View
    {
        $tokens = PersonalAccessToken::query()
            ->with('tokenable')
            ->latest('id')
            ->paginate(20);

        return view('livewire.admin.api-token-index', ['tokens' => $tokens])->title('Token API');
    }
}
