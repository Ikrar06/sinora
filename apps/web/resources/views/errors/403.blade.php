@php($alasan = trim((string) ($exception?->getMessage() ?? '')))
@include('errors.layout', [
    'kode' => 403,
    'judul' => 'Akses tidak diizinkan',
    'pesan' => $alasan !== '' && $alasan !== 'Forbidden' ? __($alasan) : 'Akun Anda tidak berwenang membuka halaman ini. Rapat hanya dapat dibuka notulis, pimpinan, atau administrator yang terkait.',
])
