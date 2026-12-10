# Kebijakan keamanan

SINORA mengelola rekaman dan notula rapat instansi pemerintah, jadi laporan celah keamanan kami tangani dengan serius.

## Melaporkan celah keamanan

**Jangan laporkan celah keamanan lewat issue publik, pull request, atau media sosial.**

1. Bila tersedia, pakai tombol **Report a vulnerability** di tab **Security** repositori ini (laporan privat GitHub).
2. Bila tombol itu tidak tersedia, hubungi pemelihara repositori lewat GitHub tanpa menyertakan rincian celah, lalu minta saluran privat untuk mengirim rinciannya.

Sertakan dalam laporan:
- bagian yang terdampak (web, layanan AI, kontrak, infrastruktur) dan versi atau commit;
- langkah mereproduksi dan dampaknya;
- usulan perbaikan, bila ada.

Kami berusaha membalas dalam 3 hari kerja dan memberi kabar perbaikan setelah celah dikonfirmasi.

## Ruang lingkup

Termasuk ruang lingkup:
- akses ke rapat, rekaman, transkrip, notula, atau PDF tanpa hak;
- pemalsuan tanda tangan, PDF, atau hasil verifikasi keaslian;
- penyalahgunaan token API, token peramban (JWT), callback, atau signed URL;
- kebocoran data rapat ke luar perangkat instansi.

Di luar ruang lingkup:
- serangan yang butuh akses fisik atau akun administrator server;
- server demo milik tim;
- akun contoh pengembangan (`*@sinora.test`), yang memang tidak boleh ada di server produksi.

## Untuk pemasang

- Buat rahasia baru dengan `infra/scripts/gen-secrets.sh` untuk setiap instalasi. Jangan memakai ulang rahasia dari lingkungan lain.
- Jangan pernah menjalankan seeder di server produksi.
- Pakai HTTPS untuk web dan layanan AI, dan isi `APP_URL` dengan tepat karena hanya origin itu yang diizinkan CORS layanan AI.
- Cabut token API yang tidak dipakai lagi dari menu **Token API**.

Rincian pengamanan ada di [`docs/manual/instalasi.md`](docs/manual/instalasi.md) dan [`docs/manual/serah-terima.md`](docs/manual/serah-terima.md).
