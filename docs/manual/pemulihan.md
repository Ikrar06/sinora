# Cadangan dan pemulihan SINORA

Prosedur KNF-18 ("dicadangkan setiap hari dengan prosedur pemulihan yang terdokumentasi"), sesuai ROLE_C_PLATFORM.md C5.5. Skrip: `infra/scripts/backup.sh` dan `infra/scripts/restore.sh`. Pemilik: Orang C.

## Yang dicadangkan

| Isi | Berkas di cadangan | Keterangan |
|---|---|---|
| Basis data MySQL web (rapat, notula, versi, pengguna, pengaturan, log audit) | `db.sql.gz` | `mysqldump --single-transaction`, tanpa mengunci tabel |
| `storage/app/private` (tanda tangan, PDF terbit, logo) | `storage.tar.gz` | |
| Teks layanan AI: `jobs/*/` (checkpoint tahap, `result.json`) dan `idempotency/` | `ai-data.tar.gz` | Opsional (`--ai-data`). **Audio tidak ikut**: `uploads/`, `*.wav`, `*.mp3`, dan berkas audio lain dilewati karena dihapus retensi (KNF-07) |
| Checksum semua berkas di atas | `SHA256SUMS` | Diperiksa `restore.sh` sebelum menimpa apa pun |

Tidak dicadangkan: `.env` dan rahasia (simpan terpisah di pengelola kata sandi tim), kode (ada di Git), model AI (unduh ulang, lihat runbook layanan AI).

Setiap cadangan adalah satu folder `sinora-YYYYMMDD-HHMMSS` di `backups/daily/`. Pada hari Minggu salinannya juga masuk `backups/weekly/`. Skrip menyimpan **7 cadangan harian dan 4 mingguan** terbaru dan menghapus sisanya. Ubah dengan variabel `KEEP_DAILY`, `KEEP_WEEKLY`, dan `WEEKLY_DAY` (1 = Senin, 7 = Minggu). Folder tujuan dibuat dengan izin 700.

## Menjadwalkan cadangan harian (02.00 WITA)

Jam cron mengikuti zona waktu server. Periksa dengan `date` di server. Bila server memakai UTC (umum di WSL dan sebagian hosting), `0 2 * * *` berjalan pukul 10.00 WITA, di tengah jam kerja; untuk 02.00 WITA tulis `0 18 * * *`. Nama folder cadangan juga memakai jam server. Berbeda dengan cadangan, retensi audio `sinora:purge-recordings` dijadwalkan Laravel pada 02.00 WITA dan tidak terpengaruh zona waktu server.

### Shared hosting (produksi)

Butuh akses SSH atau menu Cron Jobs cPanel dengan `mysqldump` (atau `mariadb-dump`), `tar`, `gzip`, dan `sha256sum`. Jika hosting tidak menyediakan `mysqldump` atau `exec`, pakai fitur cadangan bawaan hosting dan catat di IS-09.

```bash
# crontab / cPanel Cron Jobs; sesuaikan path. Tujuan cadangan DI LUAR public_html.
0 2 * * * bash $HOME/sinora/infra/scripts/backup.sh --env $HOME/sinora/apps/web/.env --storage $HOME/sinora/apps/web/storage/app/private --dest $HOME/cadangan-sinora >> $HOME/cadangan-sinora/backup.log 2>&1
```

Kredensial basis data dibaca dari `.env` Laravel dan dikirim ke `mysqldump` lewat berkas sementara ber-izin 600, bukan argumen baris perintah.

**Salin keluar server.** Cadangan di server yang sama tidak menolong bila akun hosting hilang. Minimal sepekan sekali unduh folder `weekly/` terbaru ke penyimpanan kantor Brida (bukan layanan cloud publik, karena berisi data rapat).

### PC demo dan gladi (compose `shared-hosting-like`)

```bash
bash infra/scripts/backup.sh --compose                  # hasil di backups/ (diabaikan Git)
```

Jadwalkan dengan Task Scheduler Windows (program `C:\Program Files\Git\bin\bash.exe`, argumen path skrip dan `--compose`) atau cron di WSL/Linux. Mode ini membaca MySQL dari container `mysql` dan tanda tangan/PDF dari volume `web_storage`.

### Mesin GPU (layanan AI)

Tambahkan `--ai-data` dengan nilai `SINORA_AI_DATA_DIR`, misalnya pada mesin yang menjalankan web dan AI bersama:

```bash
bash infra/scripts/backup.sh --compose --ai-data /var/lib/sinora-ai
```

## Memulihkan

`restore.sh` **menimpa** basis data dan seluruh isi `storage/app/private` (dan data AI bila `--ai-data` diberikan) dengan isi cadangan. Semua tabel dihapus dulu sebelum impor, jadi data, tabel, dan berkas yang dibuat setelah cadangan akan hilang.

**Sebelum memulihkan**, siapkan `.env` lama dari pengelola kata sandi tim, karena `.env` tidak ikut dicadangkan. Dua nilai harus sama dengan saat cadangan dibuat:

- `APP_KEY`. Rahasia autentikasi dua faktor dienkripsi dengan kunci ini. Dengan kunci lain, pengguna yang mengaktifkan 2FA (termasuk administrator) tidak bisa masuk.
- `APP_URL` (domain). Alamat verifikasi dan QR tercetak di PDF yang sudah terbit, dan PDF itu tidak berubah. Bila domain berganti, QR pada PDF yang sudah beredar tetap mengarah ke alamat lama; arahkan alamat lama ke yang baru (redirect) sebelum dibuka untuk pengguna.

1. Pilih cadangan. Yang terbaru adalah nama folder terbesar di `backups/daily/`.
2. Hentikan akses pengguna sementara: `php artisan down` (hosting) atau hentikan container `web` dan `cron` (`docker compose -f infra/docker-compose.yml --profile shared-hosting-like stop web cron`).
3. Jalankan pemulihan. Skrip memeriksa `SHA256SUMS` lalu meminta konfirmasi dengan mengetik `PULIHKAN` (lewati dengan `--yes` untuk otomasi).

   ```bash
   # Shared hosting / web native
   bash infra/scripts/restore.sh $HOME/cadangan-sinora/daily/sinora-20261001-020000 \
     --env $HOME/sinora/apps/web/.env --storage $HOME/sinora/apps/web/storage/app/private

   # PC demo/gladi (container mysql harus berjalan)
   bash infra/scripts/restore.sh backups/daily/sinora-20261001-020000 --compose
   ```

4. Jalankan `php artisan migrate --force` agar skema sesuai kode yang terpasang (tidak mengubah apa pun bila cadangan sudah memuat migrasi terbaru).
5. Bersihkan cache lalu buka kembali: `php artisan optimize:clear` dan `php artisan up` (atau nyalakan lagi `web` dan `cron` dengan `... start web cron`). Di compose, langkah 4 dan 5 dijalankan dengan `exec -T -u www-data web php artisan ...` dan `web` harus sudah menyala.
6. Periksa: masuk sebagai admin, buka satu notula final, unduh PDF-nya, dan pastikan tanda tangan tampil di PDF. Untuk notula final, halaman tanda tangan hanya menampilkan status terbit dan tombol Unduh PDF. Buka juga halaman verifikasi dari QR, lalu unggah PDF tadi: hasilnya harus "Asli dan belum diubah".

Cadangan yang checksum-nya tidak cocok ditolak dan tidak ada yang ditimpa. Coba cadangan sebelumnya.

### Memulihkan ke proyek compose lain

Untuk uji pemulihan tanpa mengganggu stack yang sedang dipakai, jalankan stack bersih dengan nama proyek dan port lain, lalu beri nama proyek yang sama lewat `COMPOSE_PROJECT_NAME` di lingkungan. `backup.sh` dan `restore.sh` memakai urutan yang sama dengan `docker compose`: `COMPOSE_PROJECT_NAME` di lingkungan, lalu `infra/.env`, lalu `sinora`. Basis data dan volume storage selalu diambil dari proyek yang sama.

```bash
COMPOSE_PROJECT_NAME=sinora-pulih bash infra/scripts/restore.sh backups/daily/sinora-20261001-020000 --compose
```

Jangan menjalankan `infra/tests/backup-restore.sh` di komputer yang stack-nya berisi data: uji itu memulihkan basis data proyek bawaan.

## Pengujian

- **Otomatis:** `bash infra/tests/backup-restore.sh` (dijalankan `ci-infra` di setiap PR yang menyentuh `infra/`). Uji ini mencadangkan, mengubah data dan berkas, memulihkan, lalu memeriksa semuanya kembali. Uji ini juga memeriksa bahwa tabel yang dibuat setelah cadangan ikut hilang dan `migrate` tetap berjalan, cadangan rusak ditolak, permintaan data AI yang tidak ada ditolak sebelum apa pun ditimpa, rotasi berjalan (dan `KEEP_DAILY=0` ditolak), mode hosting berfungsi, audio tidak ikut dicadangkan, dan kata sandi salah tidak meninggalkan cadangan setengah jadi. Butuh profil `shared-hosting-like` yang sudah berjalan dan termigrasi. `bash infra/tests/cadangan-proyek.sh` (tanpa Docker) memeriksa bahwa basis data dan volume storage diambil dari proyek compose yang sama.
- **Uji pemulihan manual (Pekan 12, M5):** pulihkan cadangan hari sebelumnya ke lingkungan `shared-hosting-like` yang bersih, ikuti langkah 1 sampai 6, dan catat hasilnya di tabel berikut.

| Tanggal | Lingkungan | Cadangan | Durasi pemulihan | Hasil | Penguji |
|---|---|---|---|---|---|
| 9 Des 2026 | Laptop Windows 11 + Docker Desktop, compose `shared-hosting-like`. Sumber: proyek `sinora-e2e` berisi notula final hasil alur E2E. Tujuan: proyek baru `sinora-pulih` (volume kosong, `APP_KEY` sama) | `sinora-20261209-201324` dari `backup.sh --compose`, dibuat di hari yang sama (DB 11,7 KB, storage 17 KB; 1 notula final, 1 tanda tangan, 1 PDF) | 25 detik (langkah 2 sampai 5) | Lulus (rincian di bawah) | Yanxe01 (C) |

Rincian uji 9 Des 2026:

- Admin masuk dan daftar pengguna tampil. Notula final (NTL-000001) terbuka dan PDF terunduh. Tanda tangan notulis dan QR tampil di PDF.
- PDF unduhan identik byte per byte dengan sumber (SHA-256 `230957a2…`), begitu juga PNG tanda tangan di `storage/app/private`. Halaman verifikasi mengenali kode dan menyatakan PDF "Asli dan belum diubah".
- Jumlah pengguna, rapat, log audit, dan migrasi sama dengan sumber. `migrate --force` setelah pemulihan: "Nothing to migrate". `storage/app/private` dapat ditulis www-data.
- Basis data dan volume storage stack lain di komputer yang sama tidak berubah (checksum tabel dan sidik berkas sebelum dan sesudah identik).
- Temuan: sebelum uji, `restore.sh` mengambil nama volume hanya dari `infra/.env`, sehingga pemulihan ke proyek lain mengosongkan storage proyek bawaan. Sudah diperbaiki (lihat bagian sebelumnya). Uji ini juga menghasilkan catatan `APP_KEY` dan `APP_URL` di awal bagian Memulihkan.
- Belum diuji: pemulihan di shared hosting asli (menunggu IS-09) dan cadangan berumur satu hari.
