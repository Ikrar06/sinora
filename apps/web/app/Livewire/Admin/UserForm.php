<?php

namespace App\Livewire\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Tambah dan ubah pengguna (UC-12, KF-19). Akun baru dibuat dengan kata sandi acak;
 * pengguna mengatur kata sandinya sendiri lewat tautan aktivasi (tautan atur ulang
 * kata sandi Fortify) yang dikirim ke email.
 */
class UserForm extends Component
{
    public ?User $user = null;

    public string $name = '';

    public string $email = '';

    public string $nip = '';

    public string $jabatan = '';

    public string $role = 'notulis';

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->user = $user;
            $this->name = $user->name;
            $this->email = $user->email;
            $this->nip = (string) $user->nip;
            $this->jabatan = (string) $user->jabatan;
            $this->role = $user->role->value;
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique(User::class, 'email')->ignore($this->user?->id),
            ],
            'nip' => ['nullable', 'string', 'max:30'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'role' => ['required', Rule::enum(UserRole::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['name' => 'nama', 'email' => 'email', 'nip' => 'NIP', 'jabatan' => 'jabatan', 'role' => 'peran'];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return ['email.unique' => 'Email ini sudah dipakai pengguna lain.'];
    }

    public function save(): void
    {
        $this->email = Str::lower(trim($this->email));

        /** @var array{name: string, email: string, nip: ?string, jabatan: ?string, role: string} $data */
        $data = $this->validate();
        $data['nip'] = ($data['nip'] ?? '') !== '' ? $data['nip'] : null;
        $data['jabatan'] = ($data['jabatan'] ?? '') !== '' ? $data['jabatan'] : null;

        if ($this->user !== null) {
            if ($this->isEditingSelf() && $data['role'] !== $this->user->role->value) {
                $this->addError('role', 'Peran akun sendiri tidak dapat diubah.');

                return;
            }

            if ($this->demotesLastActiveAdmin($data['role'])) {
                $this->addError('role', 'Peran administrator aktif terakhir tidak dapat diubah.');

                return;
            }

            $this->user->update($data);
            $changed = array_values(array_diff(array_keys($this->user->getChanges()), ['updated_at']));
            if ($changed !== []) {
                activity()
                    ->performedOn($this->user)
                    ->event('user_updated')
                    ->withProperties(['email' => $this->user->email, 'fields' => $changed])
                    ->log('Data pengguna diubah');
            }
            Flux::toast(variant: 'success', text: 'Data pengguna disimpan.');
        } else {
            $user = User::query()->create($data + [
                'password' => Str::password(32),
                'is_active' => true,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            activity()
                ->performedOn($user)
                ->event('user_created')
                ->withProperties(['email' => $user->email, 'role' => $user->role->value])
                ->log('Pengguna ditambahkan');
            $this->sendActivationLinkTo($user);
            Flux::toast(variant: 'success', text: 'Pengguna ditambahkan. Tautan aktivasi dikirim ke email.');
        }

        $this->redirectRoute('admin.users.index', navigate: true);
    }

    public function resendActivationLink(): void
    {
        if ($this->user !== null) {
            $this->sendActivationLinkTo($this->user);
            Flux::toast(variant: 'success', text: 'Tautan aktivasi dikirim ulang.');
        }
    }

    private function sendActivationLinkTo(User $user): void
    {
        Password::broker()->sendResetLink(['email' => $user->email]);

        activity()
            ->performedOn($user)
            ->event('activation_link_sent')
            ->withProperties(['email' => $user->email])
            ->log('Tautan aktivasi dikirim');
    }

    private function demotesLastActiveAdmin(string $newRole): bool
    {
        return $this->user !== null
            && $this->user->isAdmin()
            && $this->user->is_active
            && $newRole !== UserRole::Admin->value
            && UserIndex::activeAdminCount() <= 1;
    }

    public function isEditingSelf(): bool
    {
        return $this->user !== null && $this->user->is(Auth::user());
    }

    public function render(): View
    {
        return view('livewire.admin.user-form', [
            'roles' => UserRole::cases(),
        ])->title($this->user !== null ? 'Ubah Pengguna' : 'Tambah Pengguna');
    }
}
