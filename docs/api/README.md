# Dokumentasi API SINORA

API baca-saja untuk integrasi (KF-17): `GET /api/v1/meetings/{meeting_id}/minutes`.

| Berkas | Isi |
|---|---|
| `index.html` | Dokumentasi untuk dibaca di peramban (buka langsung berkasnya) |
| `openapi.yaml` | Spesifikasi OpenAPI 3.0.3 |
| `collection.json` | Koleksi Postman |

Token dibuat admin di halaman Admin, Token API, dengan kemampuan `minutes:read`.

Di aplikasi, admin bisa membuka **Admin, Token API, Dokumentasi API** (`/admin/api-tokens/dokumentasi`). Halaman itu dibaca dari anotasi controller yang sama dengan berkas di folder ini, dan menyediakan unduhan `openapi.yaml` serta `collection.json` dengan alamat contoh diganti alamat SINORA yang sedang berjalan. Karena `docs/` tidak ikut dirilis ke hosting, kedua berkas itu disalin ke `apps/web/resources/api/`.

## Memperbarui

Isi folder ini dibuat Scribe dari anotasi di `apps/web/app/Http/Controllers/Api/MeetingMinutesController.php`; jangan disunting tangan. Setelah mengubah API atau anotasinya:

```bash
cd apps/web && composer docs:api
```

Perintah itu juga menyalin `openapi.yaml` dan `collection.json` ke `apps/web/resources/api/`. Tes `ApiDocsPageTest` gagal bila salinan tertinggal.

Alamat contoh bisa diganti dengan `SCRIBE_BASE_URL=https://alamat-sinora composer docs:api`. Scribe hanya dependensi pengembangan dan tidak terpasang di server. Tes `ApiDocsTest` gagal bila contoh di dokumentasi tidak lagi sama bentuknya dengan respons API.
