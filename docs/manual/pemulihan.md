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

## Menjadwalkan cadangan harian (02.00)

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

1. Pilih cadangan. Yang terbaru adalah nama folder terbesar di `backups/daily/`.
2. Hentikan akses pengguna sementara: `php artisan down` (hosting) atau hentikan container `web` dan `cron`.
3. Jalankan pemulihan. Skrip memeriksa `SHA256SUMS` lalu meminta konfirmasi dengan mengetik `PULIHKAN` (lewati dengan `--yes` untuk otomasi).

   ```bash
   # Shared hosting / web native
   bash infra/scripts/restore.sh $HOME/cadangan-sinora/daily/sinora-20261001-020000 \
     --env $HOME/sinora/apps/web/.env --storage $HOME/sinora/apps/web/storage/app/private

   # PC demo/gladi (container mysql harus berjalan)
   bash infra/scripts/restore.sh backups/daily/sinora-20261001-020000 --compose
   ```

4. Jalankan `php artisan migrate --force` agar skema sesuai kode yang terpasang (tidak mengubah apa pun bila cadangan sudah memuat migrasi terbaru).
5. Bersihkan cache lalu buka kembali: `php artisan optimize:clear` dan `php artisan up` (atau nyalakan lagi `web` dan `cron`).
6. Periksa: masuk sebagai admin, buka satu notula final, unduh PDF-nya, dan pastikan tanda tangan tampil.

Cadangan yang checksum-nya tidak cocok ditolak dan tidak ada yang ditimpa. Coba cadangan sebelumnya.

## Pengujian

- **Otomatis:** `bash infra/tests/backup-restore.sh` (dijalankan `ci-infra` di setiap PR yang menyentuh `infra/`). Uji ini mencadangkan, mengubah data dan berkas, memulihkan, lalu memeriksa semuanya kembali. Uji ini juga memeriksa bahwa tabel yang dibuat setelah cadangan ikut hilang dan `migrate` tetap berjalan, cadangan rusak ditolak, permintaan data AI yang tidak ada ditolak sebelum apa pun ditimpa, rotasi berjalan (dan `KEEP_DAILY=0` ditolak), mode hosting berfungsi, audio tidak ikut dicadangkan, dan kata sandi salah tidak meninggalkan cadangan setengah jadi. Butuh profil `shared-hosting-like` yang sudah berjalan dan termigrasi.
- **Uji pemulihan manual (Pekan 12, M5):** pulihkan cadangan hari sebelumnya ke lingkungan `shared-hosting-like` yang bersih, ikuti langkah 1 sampai 6, dan catat hasilnya di tabel berikut.

| Tanggal | Lingkungan | Cadangan | Durasi pemulihan | Hasil | Penguji |
|---|---|---|---|---|---|
| | | | | | |
