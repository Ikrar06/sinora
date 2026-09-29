<?php

namespace Tests\Feature;

use App\Livewire\Settings\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Validasi bawaan peramban memakai bahasa peramban ("Please fill in this
 * field"), jadi formulir berisian wajib memakai `novalidate` dan pesan galat
 * datang dari server dalam bahasa Indonesia (KNF-23).
 */
class ServerValidationMessagesTest extends TestCase
{
    use RefreshDatabase;

    /** View milik C (CLAUDE.md); temuan yang sama dilaporkan ke C. */
    private const C_OWNED_VIEWS = ['livewire/admin/', 'pdf/', 'verify/'];

    public function test_forms_with_required_fields_leave_validation_to_the_server(): void
    {
        $offenders = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            $html = $file->getContents();

            if (Str::startsWith($relative, self::C_OWNED_VIEWS) || ! preg_match('/[\s:]required[\s>\/="]/', $html)) {
                continue;
            }

            preg_match_all('/<form\b[^>]*>/', $html, $forms);
            foreach ($forms[0] as $form) {
                if (! str_contains($form, 'novalidate')) {
                    $offenders[] = $relative;
                }
            }
        }

        $this->assertSame([], array_values(array_unique($offenders)), 'Formulir berisian wajib tanpa novalidate.');
    }

    public function test_login_reports_empty_fields_in_indonesian(): void
    {
        $this->post(route('login.store'), ['email' => '', 'password' => ''])
            ->assertSessionHasErrors([
                'email' => 'Kolom email wajib diisi.',
                'password' => 'Kolom kata sandi wajib diisi.',
            ]);
    }

    public function test_forgot_password_reports_empty_email_in_indonesian(): void
    {
        $this->post(route('password.email'), ['email' => ''])
            ->assertSessionHasErrors(['email' => 'Kolom email wajib diisi.']);
    }

    public function test_wrong_password_confirmation_is_reported_in_indonesian(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('password.confirm.store'), ['password' => ''])
            ->assertSessionHasErrors(['password' => 'Kata sandi yang dimasukkan salah.']);
    }

    public function test_invalid_two_factor_codes_are_reported_in_indonesian(): void
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());
        $user = User::factory()->withTwoFactor()->create();
        $login = ['email' => $user->email, 'password' => 'password'];

        $this->post(route('login.store'), $login)->assertRedirect(route('two-factor.login'));
        $this->post(route('two-factor.login.store'), ['code' => ''])
            ->assertSessionHasErrors(['code' => 'Kode autentikasi dua faktor tidak valid.']);

        $this->post(route('login.store'), $login)->assertRedirect(route('two-factor.login'));
        $this->post(route('two-factor.login.store'), ['recovery_code' => 'bukan-kode-pemulihan'])
            ->assertSessionHasErrors(['recovery_code' => 'Kode pemulihan tidak valid.']);
    }

    public function test_profile_reports_empty_name_in_indonesian(): void
    {
        $component = Livewire::actingAs(User::factory()->create())->test(Profile::class)
            ->set('name', '')
            ->call('updateProfileInformation')
            ->assertHasErrors(['name' => 'required']);

        $this->assertSame('Kolom nama wajib diisi.', $component->errors()->first('name'));
    }
}
