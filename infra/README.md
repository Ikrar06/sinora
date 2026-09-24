# infra/

Docker Compose, Dockerfile, dan skrip operasional SINORA (pemilik: Orang C).

## Pengembangan lokal (profil `dev`)

Butuh Docker Desktop yang sedang berjalan.

```bash
bash infra/scripts/gen-secrets.sh                                   # sekali: buat infra/.env + rahasia
docker compose -f infra/docker-compose.yml --profile dev up -d      # MySQL + Redis
docker compose -f infra/docker-compose.yml --profile dev ps         # cek status healthy
docker compose -f infra/docker-compose.yml --profile dev down       # berhenti (tambah -v untuk hapus data)
```

| Layanan | Alamat dari laptop | Keterangan |
|---|---|---|
| `mysql` | `127.0.0.1:${DB_FORWARD_PORT}` (default 3306) | Basis data `sinora`, pengguna `sinora`, kata sandi di `infra/.env` |
| `redis` | `127.0.0.1:${REDIS_FORWARD_PORT}` (default 6379) | Antrean web dan AI |
| `ai-mock` | `http://127.0.0.1:8100` | Profil `ai-mock`, aktif setelah `services/ai/Dockerfile` dari B tersedia |

Web Laravel dijalankan native di `apps/web` dengan `DB_HOST=127.0.0.1` dan `DB_PORT` sama dengan `DB_FORWARD_PORT`.

**Port 3306 bentrok** dengan MySQL lokal (XAMPP, Laragon)? Isi `DB_FORWARD_PORT=3307` di `infra/.env`, atau matikan MySQL lokal.

## Berkas

| Berkas | Isi |
|---|---|
| `docker-compose.yml` | Profil `dev`, `ai-mock` (profil `full` menyusul di M1) |
| `env/.env.example` | Contoh variabel berkomentar |
| `scripts/gen-secrets.sh` | Membuat `infra/.env` dan mengisi rahasia yang kosong |
| `scripts/setup-github.sh` | Label dan milestone GitHub |
