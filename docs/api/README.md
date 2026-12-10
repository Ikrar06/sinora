# Dokumentasi API SINORA

API integrasi (KF-17, ADR-005):

| Endpoint | Kemampuan token |
|---|---|
| `GET /api/v1/meetings` | `minutes:read` |
| `GET /api/v1/meetings/{id}` | `minutes:read` |
| `GET /api/v1/meetings/{meeting_id}/minutes` | `minutes:read` |
| `GET /api/v1/meetings/{meeting_id}/document` | `minutes:read` |
| `POST /api/v1/meetings` | `meetings:write` |
| `PATCH /api/v1/meetings/{id}` | `meetings:write` |
| `DELETE /api/v1/meetings/{id}` | `meetings:write` |
| `GET /api/v1/token` | token aktif apa pun |

| Berkas | Isi |
|---|---|
| `index.html` | Dokumentasi untuk dibaca di peramban (buka langsung berkasnya) |
| `openapi.yaml` | Spesifikasi OpenAPI 3.0.3 |
| `collection.json` | Koleksi Postman |

Token dibuat admin di halaman Admin, Token API. Setiap token punya `minutes:read`; `meetings:write` hanya bila **Boleh membuat dan mengubah rapat** dicentang.

Di aplikasi, admin bisa membuka **Admin, Token API, Dokumentasi API** (`/admin/api-tokens/dokumentasi`). Halaman itu dibaca dari anotasi controller yang sama dengan berkas di folder ini, dan menyediakan unduhan `openapi.yaml` serta `collection.json` dengan alamat contoh diganti alamat SINORA yang sedang berjalan. Karena `docs/` tidak ikut dirilis ke hosting, kedua berkas itu disalin ke `apps/web/resources/api/`.

## Memperbarui

Isi folder ini dibuat Scribe dari anotasi metode `__invoke` di controller `apps/web/app/Http/Controllers/Api/*Controller.php`; jangan disunting tangan. Setelah mengubah API atau anotasinya:

```bash
cd apps/web && composer docs:api
```

Perintah itu juga menyalin `openapi.yaml` dan `collection.json` ke `apps/web/resources/api/`. Tes `ApiDocsPageTest` gagal bila salinan tertinggal.

Alamat contoh bisa diganti dengan `SCRIBE_BASE_URL=https://alamat-sinora composer docs:api`. Scribe hanya dependensi pengembangan dan tidak terpasang di server. Tes `ApiDocsTest` gagal bila contoh di dokumentasi tidak lagi sama bentuknya dengan respons API untuk setiap endpoint.
