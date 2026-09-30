<?php

namespace App\Livewire\Admin;

use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Kelola token API baca-saja (KF-17, KNF-09, ROLE_C_PLATFORM.md C6): buat token Sanctum
 * dengan ability `minutes:read`, tampilkan nilainya sekali, dan cabut token.
 */
class ApiTokenIndex extends Component
{
    use WithPagination;

    /** Satu-satunya ability yang diterbitkan halaman ini. */
    public const ABILITY = 'minutes:read';

    /** Pilihan masa berlaku dalam hari; '' = tanpa batas. */
    public const EXPIRY_OPTIONS = ['30', '90', '365', ''];

    public string $name = '';

    public string $expiresInDays = '365';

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
        $token = $admin->createToken($this->name, [self::ABILITY], $expiresAt);

        activity()
            ->performedOn($token->accessToken)
            ->event('api_token_created')
            ->withProperties([
                'name' => $this->name,
                'abilities' => [self::ABILITY],
                'expires_at' => $expiresAt?->toIso8601String(),
            ])
            ->log('Token API dibuat');

        $this->plainToken = $token->plainTextToken;
        $this->reset('name', 'expiresInDays');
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
