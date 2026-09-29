# Tunnel HTTPS: Tailscale Funnel

Peramban pengguna harus bisa menjangkau layanan AI lewat HTTPS (ADR-003). Untuk integrasi dan demo dari PC GPU, tim memakai **Tailscale Funnel** agar alamatnya tetap: `https://sinora-gpu.<tailnet>.ts.net:8443`. Langkah lengkap ada di [`../deploy/README.md`](../deploy/README.md); ringkasannya di bawah.

## Sekali per PC

```bash
curl -fsSL https://tailscale.com/install.sh | sh
sudo systemctl enable --now tailscaled
sudo tailscale up --hostname=sinora-gpu
sudo tailscale set --operator=$USER
```

Di admin console Tailscale: aktifkan **MagicDNS** dan **HTTPS Certificates**, izinkan atribut `funnel` untuk mesin ini, dan (disarankan) *Disable key expiry* untuk `sinora-gpu`. Kunci Tailscale disimpan tailscaled di `/var/lib/tailscale`, bukan di repo.

## Menyalakan dan mematikan

| Keperluan | Perintah |
|---|---|
| Nyalakan akses publik AI | `services/ai/deploy/funnel.sh on` (port publik 8443 → `127.0.0.1:8100`) |
| **Matikan akses publik saja** | `services/ai/deploy/funnel.sh off` |
| Status dan URL | `funnel.sh status`, `funnel.sh url` |
| Mulai ulang layanan setelah `git pull` | `systemctl --user restart sinora-ai-api sinora-ai-worker` |

Funnel hanya mengizinkan port 443, 8443, dan 10000. AI memakai 8443; 443 disisakan untuk web saat demo.

## Konfigurasi yang harus konsisten

| Pasangan | AI (`~/.config/sinora-ai/ai.env`) | Web (`.env`) |
|---|---|---|
| Asal web | `APP_URL` = origin yang dibuka di peramban, persis | - |
| AI untuk peramban | - | `AI_PUBLIC_URL=https://sinora-gpu.<tailnet>.ts.net:8443` |
| AI untuk server web | - | `AI_SERVICE_URL`: lokal bila web di PC yang sama, URL Funnel bila di mesin lain |
| Tiga rahasia | `AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET` | nilai sama, dikirim lewat DM (bukan repo/grup) |

**Callback:** AI tidak bisa menjangkau `localhost` laptop lain, sehingga callback gagal tanpa menggagalkan job dan web memakai polling. Untuk menguji callback nyata, laptop web bergabung ke tailnet yang sama dan mengirim `callback_url` beralamat tailnet (jalur privat, tanpa Funnel).

## Keamanan endpoint publik

- Hanya `GET /v1/health` yang tanpa kredensial. Mode real tidak membuka `/docs`, `/redoc`, maupun `/openapi.json`.
- Redis, Ollama, dan port 8100 hanya `127.0.0.1`; satu-satunya jalan dari luar adalah Funnel.
- Ganti ketiga rahasia setelah masa integrasi atau bila bocor, lalu restart API dan worker.
- **Data rapat asli Brida tidak diproses lewat Funnel publik** tanpa persetujuan tim. Untuk data asli, pakai jaringan lokal atau tailnet privat.

Uji dari luar:

```bash
AI=$(services/ai/deploy/funnel.sh url)
curl -s $AI/v1/health                                        # 200
curl -s -o /dev/null -w "%{http_code}\n" $AI/v1/jobs/x       # 401
```

Quick tunnel `cloudflared tunnel --url http://127.0.0.1:8100` hanya untuk uji sesaat, karena alamatnya berganti setiap dinyalakan.
