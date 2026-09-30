<?php

namespace App\Livewire\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Daftar pengguna untuk Administrator (UC-12, KF-19, ROLE_C_PLATFORM.md C6).
 * Akun tidak pernah dihapus, hanya dinonaktifkan agar riwayat tetap utuh.
 */
class UserIndex extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $role = '';

    #[Url]
    public string $status = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function toggleActive(int $userId): void
    {
        $user = User::query()->findOrFail($userId);

        if ($user->is(Auth::user())) {
            Flux::toast(variant: 'danger', text: 'Anda tidak dapat menonaktifkan akun sendiri.');

            return;
        }

        if ($user->is_active && $user->isAdmin() && self::activeAdminCount() <= 1) {
            Flux::toast(variant: 'danger', text: 'Administrator aktif terakhir tidak dapat dinonaktifkan.');

            return;
        }

        $user->update(['is_active' => ! $user->is_active]);

        activity()
            ->performedOn($user)
            ->event($user->is_active ? 'user_activated' : 'user_deactivated')
            ->withProperties(['email' => $user->email, 'role' => $user->role->value])
            ->log($user->is_active ? 'Akun pengguna diaktifkan kembali' : 'Akun pengguna dinonaktifkan');

        Flux::toast(
            variant: 'success',
            text: $user->is_active ? "Akun {$user->name} diaktifkan kembali." : "Akun {$user->name} dinonaktifkan.",
        );
    }

    public static function activeAdminCount(): int
    {
        return User::query()->where('role', UserRole::Admin)->where('is_active', true)->count();
    }

    public function render(): View
    {
        $users = User::query()
            ->when($this->search !== '', function (Builder $query): void {
                $term = '%'.$this->search.'%';
                $query->where(fn (Builder $q) => $q->where('name', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('nip', 'like', $term));
            })
            ->when(UserRole::tryFrom($this->role) !== null, fn (Builder $q) => $q->where('role', $this->role))
            ->when($this->status === 'aktif', fn (Builder $q) => $q->where('is_active', true))
            ->when($this->status === 'nonaktif', fn (Builder $q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15);

        return view('livewire.admin.user-index', [
            'users' => $users,
            'roles' => UserRole::cases(),
        ])->title('Kelola Pengguna');
    }
}
