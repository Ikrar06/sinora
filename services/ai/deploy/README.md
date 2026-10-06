# Deploy layanan AI di PC GPU: service systemd dan Tailscale Funnel

Panduan menyalakan layanan AI SINORA terus-menerus di PC GPU (Windows 11 + WSL2), lalu membukanya ke laptop lain lewat HTTPS beralamat tetap memakai **Tailscale Funnel**. Dipakai untuk integrasi dengan web (Orang A) dan demo. Runbook umum (model, log, pemecahan masalah) ada di [`../README.md`](../README.md#runbook-operasional-pc-gpu-demo-dan-gladi).

| Berkas | Isi |
|---|---|
| `install.sh` | Pasang unit systemd pengguna dan buat `~/.config/sinora-ai/ai.env` (rahasia baru, izin 600) bila belum ada |
| `systemd/sinora-ai-redis.service` | Redis antrean di `127.0.0.1:6390` (container) |
| `systemd/sinora-ai-api.service` | API di `127.0.0.1:8100` |
| `systemd/sinora-ai-worker.service` | Worker pipeline (satu proses, GPU) |
| `funnel.sh` | `on`, `off`, `status`, dan `url` untuk Funnel AI (port publik 8443 → `127.0.0.1:8100`) |

Semua port layanan hanya mendengar `127.0.0.1`. Satu-satunya jalan dari luar adalah Funnel, dan Funnel bisa dimatikan dengan satu perintah.

## 1. Tailscale di WSL (sekali)

Perintah bertanda `sudo` dijalankan pemilik PC.

```bash
curl -fsSL https://tailscale.com/install.sh | sh            # memasang tailscale + tailscaled (systemd)
sudo systemctl enable --now tailscaled
sudo tailscale up --hostname=sinora-gpu                      # buka tautan login yang dicetak, masuk ke tailnet tim
sudo tailscale set --operator=$USER                          # agar `tailscale funnel` tidak butuh sudo
```

Di [admin console Tailscale](https://login.tailscale.com/admin):

1. **DNS** → aktifkan **MagicDNS** dan **HTTPS Certificates**. Nama tailnet (misalnya `tail1234.ts.net`) tercantum di halaman ini.
2. **Access controls** → tambahkan atribut Funnel untuk mesin ini. Tombol "Enable Funnel" biasanya menulis ini otomatis saat `tailscale funnel` pertama kali dijalankan:
   ```json
   "nodeAttrs": [{ "target": ["autogroup:member"], "attr": ["funnel"] }]
   ```
3. (Disarankan) **Machines** → `sinora-gpu` → *Disable key expiry*, agar mesin tidak keluar sendiri di tengah masa integrasi.

Kunci atau token Tailscale disimpan tailscaled di `/var/lib/tailscale`, bukan di repo.

## 2. Layanan AI sebagai service systemd (sekali)

```bash
services/ai/deploy/install.sh                  # unit + ~/.config/sinora-ai/ai.env
sudo loginctl enable-linger $USER              # service tetap jalan tanpa terminal terbuka
nano ~/.config/sinora-ai/ai.env                # isi APP_URL (lihat bagian 4)
systemctl --user enable --now sinora-ai-redis sinora-ai-api sinora-ai-worker
uv run sinora-ai doctor                        # dengan env yang sama; harus "Siap."
services/ai/deploy/funnel.sh on                # cetak https://sinora-gpu.<tailnet>.ts.net:8443
```

| Keperluan | Perintah |
|---|---|
| Status | `systemctl --user status sinora-ai-api sinora-ai-worker sinora-ai-redis` |
| Log | `journalctl --user -u sinora-ai-worker -f` (juga `-u sinora-ai-api`) |
| Mulai ulang setelah ganti `ai.env` | `systemctl --user restart sinora-ai-api sinora-ai-worker` |
| **Perbarui kode** (setelah ada commit baru di `main`) | `services/ai/deploy/update.sh` (lihat bagian 3b; jangan `git pull` lalu lupa restart) |
| Matikan layanan | `systemctl --user stop sinora-ai-worker sinora-ai-api sinora-ai-redis` |
| **Matikan akses publik saja** | `services/ai/deploy/funnel.sh off` |
| Nyalakan lagi akses publik | `services/ai/deploy/funnel.sh on` |

Ollama tetap memakai service sistemnya sendiri (`ollama.service`) di `127.0.0.1:11434`. Model Hugging Face diambil dari cache pengguna (`HF_HUB_OFFLINE=1`).

## 2b. Memperbarui layanan dengan aman

Layanan membaca kode dari working tree, dan konfigurasi (`configs/*.yaml`) dibaca ulang setiap job. Karena itu `git pull` pada layanan yang sedang berjalan membuat **kode di memori lebih lama dari konfigurasi di disk**. Kasus nyata 30 Sep 2026: `git pull` membawa kunci baru `chunks.short_standalone` (#58) ke `default.yaml`, sedangkan worker lama belum mengenalnya, sehingga satu job gagal di tahap `normalize`.

Gunakan skrip pembaruan, bukan `git pull` manual:

```bash
services/ai/deploy/update.sh --cek    # hanya periksa: aman diperbarui sekarang?
services/ai/deploy/update.sh          # pull, sinkronkan venv, doctor, restart, cek health
```

| Urutan | Yang dikerjakan | Bila gagal |
|---|---|---|
| 1 | Menolak bila ada job `running`/`queued`, antrean RQ tidak kosong, atau sesi live aktif | Tunggu kosong lalu ulangi; tidak ada yang berubah |
| 2 | `git pull --ff-only` dan `uv sync --extra gpu` | Berhenti; tidak ada merge atau penimpaan |
| 3 | `sinora-ai doctor` dengan kode baru, **sebelum** restart | Berhenti dengan petunjuk kembali (`git checkout <commit lama>`); layanan belum di-restart |
| 4 | Restart API dan worker, tunggu `/v1/health` | Petunjuk membaca `journalctl` |

Pengaman tambahan di kode: bila konfigurasi di disk tidak cocok dengan kode, worker **menolak start** (kode keluar 4) dan job gagal dengan pesan jelas yang menyebut kunci bermasalah dan perintah restart, bukan teks mentah validasi.

Jika Anda terlanjur `git pull` manual: jalankan `sinora-ai doctor`, lalu `systemctl --user restart sinora-ai-api sinora-ai-worker` saat tidak ada job aktif.

## 3. Alamat publik

| Layanan | URL | Tujuan lokal |
|---|---|---|
| AI (`ai-api`) | `https://sinora-gpu.<tailnet>.ts.net:8443` | `http://127.0.0.1:8100` |
| Live (WebSocket) | `wss://sinora-gpu.<tailnet>.ts.net:8443/v1/live` | sama |
| Web (hanya saat demo) | `https://sinora-gpu.<tailnet>.ts.net` (port 443) | web lokal (mode demo) |

Nama pastinya dicetak oleh `funnel.sh url`. Alamat ini tetap selama nama mesin dan tailnet tidak berubah. Funnel hanya mengizinkan port 443, 8443, dan 10000.

## 4. Konfigurasi yang harus konsisten

| Pasangan | AI (`~/.config/sinora-ai/ai.env`) | Web (`.env`) |
|---|---|---|
| Asal web | `APP_URL` = origin web yang **dibuka di browser**, persis (skema, host, port). Dipakai untuk CORS dan cek `Origin` WebSocket. Web yang dibuka dari lebih dari satu alamat (misalnya `localhost` dan nama Funnel) menambahkan sisanya di `AI_CORS_ORIGINS`, dipisah koma | – |
| Alamat AI untuk browser | – | `AI_PUBLIC_URL=https://sinora-gpu.<tailnet>.ts.net:8443` (unggah langsung, pemutar, `wss://` live) |
| Alamat AI untuk server web | – | `AI_SERVICE_URL`: `http://127.0.0.1:8100` bila web di PC yang sama (native), `http://host.docker.internal:8100` bila web di container, atau URL Funnel bila web di mesin lain |
| Callback AI → web | `callback_url` dikirim web per job | Web di PC yang sama: alamat lokal (tidak lewat internet). Web di mesin lain tanpa alamat publik: **callback tidak sampai, web memakai polling** |
| Tiga rahasia | `AI_API_KEY`, `AI_JWT_SECRET`, `AI_CALLBACK_SECRET` | nilai yang sama. Dikirim lewat DM, tidak lewat repo atau grup |

### Mode integrasi (web di laptop Orang A, AI di PC GPU)

Pilihan paling sederhana:

1. Orang A menjalankan web di laptopnya, misalnya `http://localhost:8000`, dan membukanya di browser laptop itu.
2. Di PC GPU, `APP_URL=http://localhost:8000` (origin yang dilihat browser Orang A). CORS dan cek `Origin` hanya membandingkan string origin, jadi `localhost` di laptop Orang A diterima walaupun AI berada di mesin lain.
3. Web Orang A: `AI_PUBLIC_URL` dan `AI_SERVICE_URL` diisi URL Funnel AI (port 8443).
4. **Callback:** AI tidak bisa menjangkau `localhost` laptop Orang A. Callback gagal tanpa menggagalkan job (menyerah setelah 4 percobaan). Web memakai polling `GET /v1/jobs/{id}` dari scheduler (sudah menjadi cadangan wajib di kontrak) dan mengabaikan status dengan `seq` yang tidak naik.
5. Bila callback nyata perlu diuji: Orang A memasang Tailscale di laptopnya dan bergabung ke tailnet yang sama, lalu mengirim `callback_url` berupa alamat tailnet laptopnya (`http://<laptop>.<tailnet>.ts.net:8000/...`). Jalur tailnet privat ini tidak memakai Funnel dan tidak terbuka ke internet.

## 5. Keamanan endpoint publik

- **Autentikasi:** semua endpoint selain `GET /v1/health` wajib `Authorization: Bearer <AI_API_KEY>` (server web) atau JWT HS256 `AI_JWT_SECRET` berumur paling lama 15 menit (browser). Playback dan live memakai `?token=`. Tes otomatis ada di `tests/unit/test_auth.py`, dan uji dari luar ada di bagian 7.
- **Rahasia:** tiga rahasia terpisah, masing-masing 256 bit acak (`openssl rand -hex 32` oleh `install.sh`). Ganti ketiganya setelah masa integrasi atau bila bocor, lalu restart API dan worker.
- **Batas yang tetap berlaku:** bagian unggahan paling besar 8 MiB (`413 part_too_large`), durasi paling lama 4 jam (`422 audio_too_long`), ukuran harus cocok dengan `size_bytes` (`422 size_mismatch`), dan CORS hanya `APP_URL` ditambah `AI_CORS_ORIGINS` (kosong bila tidak diisi).
- **Permukaan:** Redis, Ollama, dan port 8100 hanya `127.0.0.1`. Hanya Funnel 8443 yang publik.
- **Mematikan:** `services/ai/deploy/funnel.sh off` menutup akses publik seketika; layanan lokal tetap berjalan.
- Data rapat asli Brida tidak diproses lewat Funnel publik tanpa persetujuan tim. Untuk data asli, pakai jaringan lokal atau tailnet privat.

## 6. Menyala otomatis setelah Windows login

1. **systemd di WSL** sudah aktif (`/etc/wsl.conf` berisi `[boot] systemd=true`). Service `--user` di atas menyala otomatis saat distro WSL menyala (butuh `enable-linger`).
2. **Task Scheduler Windows** menyalakan WSL saat login:
   - Buka *Task Scheduler* → *Create Task*.
   - *General*: nama `SINORA WSL`; pilih "Run only when user is logged on".
   - *Triggers*: *At log on* (pengguna ini), *Delay task for*: 1 menit (memberi waktu Docker Desktop menyala).
   - *Actions*: *Start a program*. Program `C:\Windows\System32\wsl.exe`, argumen `-d Ubuntu-24.04 --exec /bin/sh -c "sleep infinity"`.
   - *Settings*: hapus centang "Stop the task if it runs longer than".
   Proses `sleep infinity` menjaga distro tetap hidup. Tanpa itu WSL bisa berhenti setelah semua terminal ditutup.
3. **Docker Desktop** → *Settings* → *General* → "Start Docker Desktop when you sign in" (dibutuhkan Redis).
4. **Mencegah PC tidur** selama jam integrasi atau demo (PowerShell sebagai pengguna biasa):
   ```powershell
   powercfg /change standby-timeout-ac 0      # jangan tidur saat tersambung listrik
   powercfg /change hibernate-timeout-ac 0
   # setelah selesai, kembalikan (misalnya 30 menit):
   powercfg /change standby-timeout-ac 30
   ```
   Alternatif tanpa mengubah pengaturan: PowerToys *Awake* ("Keep awake indefinitely" selama sesi).

## 7. Uji dari luar

```bash
AI=$(services/ai/deploy/funnel.sh url)
curl -s $AI/v1/health                                                  # 200 {"status":"ok",...}
curl -s -o /dev/null -w "%{http_code}\n" $AI/v1/jobs/x                 # 401 (tanpa Bearer)
curl -s -o /dev/null -w "%{http_code}\n" -X POST $AI/v1/uploads \
  -H 'Content-Type: application/json' -d '{}'                         # 401 (tanpa JWT)
curl -s -o /dev/null -D - -X OPTIONS $AI/v1/uploads -H "Origin: https://asing.example" \
  -H "Access-Control-Request-Method: POST" | grep -i "HTTP/\|allow-origin"   # 400, tanpa allow-origin
```
