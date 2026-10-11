# Pemecahan masalah

Lihat dulu log: `journalctl --user -u sinora-ai-worker -f` (juga `-u sinora-ai-api`), checkpoint `$SINORA_AI_DATA_DIR/jobs/<job_id>/stage_<tahap>.json`, dan status `curl -H "Authorization: Bearer $AI_API_KEY" localhost:8100/v1/jobs/<job_id>`. Setelah penyebab diperbaiki, `POST /v1/jobs/{id}/retry` melanjutkan dari checkpoint terakhir dengan `job_id` yang sama.

| Gejala | Penyebab umum | Langkah |
|---|---|---|
| `doctor` "Belum siap" dengan `model_asr` gagal | Model belum di cache, atau `SINORA_MODEL_DIR`/`HF_HOME` berbeda dari saat unduh | Ulangi unduhan ([setup](setup-wsl2-gpu.md#5-model)) dengan env yang sama |
| Job gagal `INTERNAL` "Lingkungan worker tidak siap: Konfigurasi tidak cocok dengan kode (kunci tidak dikenal ...)" atau worker keluar dengan kode 4 | Konfigurasi di disk lebih baru atau lebih lama dari kode yang berjalan (`git pull` tanpa restart) | Saat tidak ada job aktif: `deploy/update.sh`, atau `sinora-ai doctor` lalu `systemctl --user restart sinora-ai-api sinora-ai-worker` ([deploy/README.md](../deploy/README.md#2b-memperbarui-layanan-dengan-aman)) |
| `doctor` "paket_qwen_asr" | Kandidat Qwen dipilih tetapi `qwen-asr` belum terpasang | [model.md](model.md#penantang-qwen3-asr), atau kembali ke `faster_whisper` |
| Job gagal `LLM_UNAVAILABLE` | Ollama mati atau URL salah (di container: `http://ollama:11434`) | `curl $SINORA_AI_OLLAMA_URL/api/tags`, nyalakan Ollama, lalu retry |
| Job gagal `OUT_OF_MEMORY` | Proses lain memakai GPU atau model Ollama tertinggal | `nvidia-smi`; `curl localhost:11434/api/generate -d '{"model":"<tag>","keep_alive":0}'`; retry |
| Job gagal `STT_FAILED` "Mesin ASR tidak dapat dimuat" | Paket atau konfigurasi mesin ASR tidak tersedia | Baca pesannya; perbaiki kandidat atau pasang paket |
| Job gagal `STT_FAILED` "Tidak ada ucapan" | Audio hening/derau, atau ambang VAD terlalu ketat | Periksa `audit` di `stage_transcribe.json`; `vad.min_rms_dbfs`, `vad.min_speech_ratio` |
| Hasil berisi teks contoh | `SINORA_AI_REAL_ENGINES` kosong (stub) atau backend `mock` | `SINORA_AI_REAL_ENGINES=all`, `SINORA_AI_JOBS_BACKEND=pipeline`, restart worker |
| `libcublas.so.12 not found` | `LD_LIBRARY_PATH` belum diatur | `source scripts/env.sh` (native); image `gpu` dan unit systemd sudah mengaturnya |
| Model mencoba diunduh saat job | Cache kosong dan `HF_HUB_OFFLINE=1` | Unduh sekali dengan internet, lalu `doctor` |
| Peramban ditolak CORS atau WebSocket 403 | `APP_URL` tidak sama persis dengan origin web (skema, host, port) | Samakan `APP_URL`, restart API |
| Web tidak menerima callback | Web tidak terjangkau dari PC GPU | Job tetap selesai; web memakai polling. Uji callback lewat tailnet privat |
| Job tertahan `queued` | Worker mati, atau sesi live aktif (worker menunda job) | Log worker; akhiri sesi live; `docker exec sinora-ai-redis redis-cli get sinora:live:active` |
| Worker kedua langsung keluar | Kunci satu worker `sinora:worker:lock` | Memang disengaja; hentikan worker lain |
| Job `failed` "Worker berhenti di tengah pekerjaan" | Worker/PC mati saat job berjalan | Retry setelah worker menyala |
| Topik terlalu banyak atau judul kembar | Rapat tanpa agenda dengan embedder cadangan (tanpa BGE-M3) | Pastikan `embedding` nyata dipilih; isi `meeting.agenda` bila ada |
| Funnel tidak bisa diakses | tailscaled mati, sertifikat HTTPS belum aktif, atau WSL tertidur | `tailscale status`, `funnel.sh status`, Task Scheduler + `powercfg` |
| Transkrip live lambat (> 10 detik) | GPU sibuk atau model live terlalu besar | Hindari job batch bersamaan; `live.model: small` (bawaan) |
| Web 500 pada profil `shared-hosting-like` dari WSL | `storage/` milik uid 1000, Apache `www-data` | `APACHE_RUN_USER/GROUP=#1000` di override dev (temuan di issue #8, milik C) |
