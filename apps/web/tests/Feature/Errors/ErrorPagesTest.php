<?php

use App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

it('menampilkan halaman 404 bermerek dengan tautan ke halaman masuk bagi tamu', function () {
    $this->get('/halaman-yang-tidak-ada')
        ->assertNotFound()
        ->assertSee('Halaman tidak ditemukan')
        ->assertSee('SINORA')
        ->assertSee('Ke halaman masuk')
        ->assertDontSee('build/assets', false);
});

it('mengarahkan pengguna yang sudah masuk ke dasbor dari halaman 404', function () {
    $this->actingAs(User::factory()->create())
        ->get('/halaman-yang-tidak-ada')
        ->assertNotFound()
        ->assertSee('Ke dasbor');
});

it('menampilkan alasan dari exception pada 403 dan pesan bawaan bila kosong', function () {
    expect(view('errors.403', ['exception' => new HttpException(403, 'Akun Anda dinonaktifkan.')])->render())
        ->toContain('Akun Anda dinonaktifkan.');

    expect(view('errors.403', ['exception' => new HttpException(403)])->render())
        ->toContain('Akun Anda tidak berwenang membuka halaman ini');
});

it('merender setiap halaman galat tanpa Vite dan dengan teks berbahasa Indonesia', function (int $kode, string $judul) {
    $html = view("errors.$kode", ['exception' => new HttpException($kode)])->render();

    expect($html)->toContain($judul)
        ->toContain('lang="id"')
        ->toContain('noindex')
        ->not->toContain('@vite')
        ->not->toContain('/build/');
})->with([
    [401, 'Perlu masuk terlebih dahulu'],
    [403, 'Akses tidak diizinkan'],
    [404, 'Halaman tidak ditemukan'],
    [419, 'Sesi sudah berakhir'],
    [429, 'Terlalu banyak percobaan'],
    [500, 'Terjadi kesalahan pada server'],
    [503, 'Sedang dalam pemeliharaan'],
]);
