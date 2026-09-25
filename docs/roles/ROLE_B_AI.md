# Panduan Orang B: AI Engineer (Python)

**Proyek:** SINORA, Sistem Notulensi Rapat Otomatis · Project 2 RPL · Mitra Brida Kota Makassar
**Peran:** Pemilik layanan AI di `services/ai/` dan pemilik bersama `contracts/`
**Cara pakai:** simpan file ini sebagai `docs/roles/ROLE_B_AI.md`. Bagian R1 sampai R12 (R = peran) khusus untuk kamu; Bagian Bersama (B1 sampai B8) di akhir file sama untuk seluruh tim.
**Perangkat:** disarankan kamu pemilik PC RTX 3060 12 GB, karena seluruh pipeline dikembangkan dan diuji di GPU tersebut.

---

## R1. Ringkasan tanggung jawab

Kamu membangun "otak" SINORA: layanan yang menerima rekaman dan mengembalikan `AiResult` (B6.4), plus server transkrip live. Semua berjalan lokal.

| Area | Kebutuhan SRS |
|---|---|
| Normalisasi audio + transkripsi Bahasa Indonesia bercap waktu | KF-07 |
| Diarisasi + penyelarasan pembicara ke segmen | KF-08 |
| Glosarium sebagai konteks STT | KF-13 |
| Pembersihan transkrip (kata pengisi, partikel dialek) | UC-05 langkah 5 |
| Segmentasi topik dengan dan tanpa agenda | KF-22, UC-05 langkah 6 |
| Ekstraksi terstruktur + penggabungan + bahasa baku | KF-10 |
| Validasi bukti (grounding) + penandaan | KF-11, KNF-21 |
| Checkpoint per tahap + retry | KF-21 |
| Transkrip live via WebSocket | KF-05 (server), KNF-12 |
| Saran nama pembicara (pengembangan) | Pendukung KF-09 |
| Tanpa layanan AI pihak ketiga, manajemen VRAM | KNF-01, BT-02, BT-03 |
| Kinerja 60 menit rekaman ≤ 20 menit | KNF-13, KNF-14 |
| Model dapat diganti lewat konfigurasi | KNF-27 |
| Kualitas (bersama C yang mengukur) | KNF-19 s.d. KNF-22 |

Yang **bukan** tugasmu: UI dan database web (A), evaluasi resmi, dataset, Docker Compose, CI (C). Kamu tetap pemilik `services/ai/Dockerfile`.

## R2. Path milikmu

- `services/ai/**`
- `contracts/**` bersama A. Kamu **penulis utama** skema `ai_result`, OpenAPI layanan AI, pesan live, dan fixture, karena kamu yang memproduksi data tersebut.

Yang kamu **sediakan untuk anggota lain**:

| Untuk | Apa | Target | Titik tunggu |
|---|---|---|---|
| A | Pengesahan kontrak v1.0 di rapat kontrak. Draf skema, OpenAPI, dan fixture tervalidasi **sudah tersedia** di `contracts/` (28 segmen, 3 pembicara, 2 topik, 11 butir, 1 butir bertanda); kamu memeriksa, memperluas bila perlu, dan menambah `sample_meeting_30s.wav` | M0 | T2 |
| A | Mode mock (`SINORA_AI_MODE=mock`): REST + callback + WebSocket live palsu | Akhir M0 | T3 |
| A | Pipeline asli di balik REST | Pekan 6 | T7 |
| C | CLI `sinora-ai run` untuk evaluasi, dengan opsi tahap dan konfigurasi | Pekan 4 (STT+diarisasi), Pekan 5 (lengkap) | T8 |
| C | `services/ai/Dockerfile` yang bisa dibangun | Pekan 3 | - |
| C | Log waktu per tahap di `timings_ms` | Pekan 5 | - |

## R3. Setup lingkungan lokal

1. Ubuntu atau WSL2 dengan driver NVIDIA terbaru, CUDA runtime yang cocok dengan versi PyTorch, ffmpeg, Docker + NVIDIA Container Toolkit.
2. Pasang `uv`. Di `services/ai`: `uv sync`.
3. Pasang Ollama, unduh kandidat LLM (tag Q4) dan pastikan `ollama run` bekerja. Catat tag persis di `configs/`.
4. Buat token Hugging Face, terima syarat model pyannote di halaman modelnya, unduh sekali, lalu set `HF_HUB_OFFLINE=1` agar berjalan offline. **Token tidak masuk Git.**
5. Unduh model faster-whisper ke direktori cache (`SINORA_MODEL_DIR`) agar tidak mengunduh saat runtime.
6. Jalankan: `uv run uvicorn sinora_ai.api.main:app --port 8100` dan `uv run python -m sinora_ai.worker.run`.
7. Verifikasi GPU: `uv run python -m sinora_ai.cli doctor` (buat perintah ini) mencetak versi CUDA, VRAM bebas, dan model yang tersedia.

## R4. Struktur paket

```
services/ai/
├── pyproject.toml            # uv, ruff, mypy, pytest
├── Dockerfile                # base CUDA runtime + python + ffmpeg
├── configs/
│   ├── default.yaml
│   └── candidates/           # stt_large_v3.yaml, stt_turbo.yaml, llm_qwen35_9b.yaml, ...
├── sinora_ai/
│   ├── config.py             # pydantic-settings + loader YAML
│   ├── schemas.py            # model Pydantic yang mencerminkan AiResult v1.0
│   ├── api/
│   │   ├── main.py           # FastAPI app
│   │   ├── auth.py           # bearer secret, verifikasi JWT live
│   │   ├── routes_jobs.py
│   │   └── routes_live.py
│   ├── worker/
│   │   ├── queue.py          # RQ, antrean "sinora-ai"
│   │   ├── tasks.py          # process_job(job_id)
│   │   └── run.py            # worker 1 proses
│   ├── pipeline/
│   │   ├── orchestrator.py   # urutan tahap, checkpoint, progres, callback
│   │   ├── normalize.py
│   │   ├── stt.py
│   │   ├── diarize.py
│   │   ├── align.py          # tetapkan pembicara ke segmen/kata
│   │   ├── clean.py
│   │   ├── segment.py        # topik: agenda sebagai jangkar atau deteksi
│   │   ├── extract.py        # LLM per jendela → item + bukti
│   │   ├── merge.py          # deduplikasi antarjendela, pengelompokan topik
│   │   ├── compose.py        # penulisan ulang ke bahasa baku + cek fakta baru
│   │   ├── validate.py       # pencocokan kutipan, penandaan
│   │   └── prompts/          # *.md (Jinja2), berversi: extract_v1.md, topics_v1.md, clean_v1.md, compose_v1.md
│   ├── llm/
│   │   └── ollama_client.py  # chat + format JSON schema + keep_alive
│   ├── live/
│   │   ├── server.py         # sesi WebSocket
│   │   └── streaming_asr.py  # VAD + buffer bergulir
│   ├── gpu.py                # muat/lepas model, kunci GPU, log VRAM
│   ├── callback.py           # POST bertanda tangan HMAC
│   ├── mock/                 # mode mock dari fixture
│   └── cli.py                # doctor, run, stage
└── tests/
    ├── data/                 # audio pendek sintetis (< 1 MB), transkrip tiruan
    ├── unit/
    └── integration/          # ditandai @pytest.mark.gpu
```

## R5. Desain pipeline

Setiap tahap membaca checkpoint tahap sebelumnya dan menulis `/data/results/{job_id}/stage_{nama}.json`. `orchestrator` melewati tahap yang checkpoint-nya sudah ada saat retry (KF-21). Setelah tiap tahap: perbarui status di Redis, kirim callback `job.progress`.

### R5.1 `normalize`
- `ffmpeg -i in -ac 1 -ar 16000 -af loudnorm -c:a pcm_s16le out.wav`.
- Tolak jika durasi lebih dari 4 jam (`AUDIO_TOO_LONG`) atau berkas tidak ada (`AUDIO_NOT_FOUND`).

### R5.2 `transcribe` (KF-07, KF-13)
- faster-whisper, `language="id"`, `vad_filter=True`, `word_timestamps=True`, `beam_size=5`, `compute_type=int8_float16`.
- `initial_prompt`: "Rapat {judul}. Brida Kota Makassar. Istilah: {daftar istilah glosarium}." dipotong di bawah ±200 token.
- Keluaran: segmen dengan kata dan cap waktu. **Lepas model** setelah selesai (`del model`, `gc.collect()`, `torch.cuda.empty_cache()`).

### R5.3 `diarize` + `align` (KF-08)
- pyannote pada `out.wav`, dengan `min_speakers`/`max_speakers` dari `options` jika ada.
- Tetapkan pembicara ke **kata** berdasarkan irisan waktu terbesar; pecah segmen Whisper jika pembicara berganti di tengah segmen. Kata tanpa irisan → pembicara terdekat dalam 0,5 detik, jika tidak ada `null`.
- Beri label `SPK_1..n` berurutan berdasarkan kemunculan pertama. Hitung `talk_time_ms`; pilih `sample` 3 sampai 5 detik yang paling jelas (segmen terpanjang tanpa tumpang tindih).
- Beri ulang `id` segmen 1..N setelah pemecahan.

### R5.4 `clean`
- Aturan: hapus kata pengisi (`ee`, `eh`, `em`, `hmm`), pengulangan kata beruntun, partikel dialek di akhir klausa (`ji`, `mi`, `toh`, `di'`, `ki'`) **hanya jika berdiri sendiri di akhir klausa** (jangan hapus kata depan "di").
- Opsional LLM per blok untuk ejaan, dengan larangan menambah informasi. Simpan `text_raw` (asli) dan `text_clean`.

### R5.5 `segment` (KF-22)
- Kalimat → embedding (BGE-M3 atau multilingual-e5, CPU).
- **Jika ada agenda:** pecah agenda menjadi butir; hitung kemiripan setiap jendela 60 detik terhadap butir agenda; tetapkan batas saat butir agenda dominan berganti; `source = "agenda"`.
- **Jika tidak ada agenda:**
  1. Ambil 8 menit pertama, minta LLM mengekstrak topik yang disebut pimpinan (pseudo-agenda). Jika ada, perlakukan seperti agenda.
  2. Jika tidak ada, deteksi batas gaya TextTiling: skor kedalaman lembah kemiripan antarjendela, ambang = rata-rata dikurangi setengah simpangan baku.
  3. Terapkan panjang topik minimal 3 menit dan maksimal 15 menit (gabung atau pecah).
  4. LLM memberi judul setiap topik (maksimal 8 kata). `source = "detected"`.
- Gabungkan topik yang dibahas ulang jika kemiripan ringkasan ≥ 0,85.

### R5.6 `extract` (KF-10)
- Jendela 6 menit dengan tumpang tindih 1 menit, memuat segmen berlabel `[id] SPK_n: teks`.
- Panggil Ollama dengan `format` = JSON schema internal `ExtractionOutput` dan `options.temperature = 0`.
- Aturan prompt (`prompts/extract_v1.md`):
  - Hanya catat hal yang **diucapkan** di jendela ini; setiap butir wajib menyertakan `evidence` berupa `segment_id` dan kutipan **persis** (maksimal 20 kata) dari segmen itu.
  - `keputusan` hanya jika ada penanda kesepakatan eksplisit ("disepakati", "diputuskan", "oke kita pakai", "setuju") dari pimpinan atau forum. Usulan yang ditolak atau tidak ditanggapi → `usulan`.
  - `tindak_lanjut` wajib punya kata kerja tindakan; `assignee` dan `due_date` diisi **hanya jika disebut**. Tanggal relatif ("Jumat depan") dihitung dari `meeting.date` yang diberikan di konteks.
  - Jangan menebak nama; gunakan label pembicara atau jabatan yang disebut.
- Validasi keluaran dengan Pydantic; jika gagal, ulangi sekali dengan pesan galat; jika tetap gagal, tandai jendela di `warnings` (bukan menggagalkan seluruh job).

### R5.7 `merge` + `compose`
- Deduplikasi antarjendela: section sama dan kemiripan teks ≥ 0,9 → satukan, gabungkan bukti.
- Tetapkan `topic_id` dari waktu segmen bukti pertama.
- `compose`: LLM menulis ulang `text` ke bahasa Indonesia baku tanpa mengubah makna. **Cek fakta baru:** angka, tanggal, dan nama diri di teks hasil harus muncul di segmen bukti; jika tidak, kembalikan teks sebelum compose dan beri `flag_reason = "new_fact_in_text"` bila tetap ada.
- Buat butir `pembukaan` dan `penutup` dari awal dan akhir rapat dengan aturan bukti yang sama.
- Lepas LLM dari VRAM di akhir (`keep_alive: 0`).

### R5.8 `validate` (KF-11, KNF-21)
- Untuk setiap bukti: segmen harus ada; `rapidfuzz.fuzz.partial_ratio(kutipan, text_raw)` atau terhadap `text_clean` ≥ 85.
- Butir tanpa bukti valid → `flagged = true`, `flag_reason = "evidence_not_found"` atau `"evidence_empty"`.
- Validasi akhir `AiResult` terhadap `contracts/schemas/ai_result.schema.json` sebelum ditulis. Jika gagal, `LLM_INVALID_OUTPUT`.

### R5.9 Manajemen GPU (BT-03, KNF-13)
- Worker RQ **satu proses**; satu job sekaligus.
- Urutan muat: Whisper → lepas → pyannote → lepas → LLM via Ollama → lepas. Log VRAM sebelum dan sesudah setiap tahap.
- Tangkap `CUDA out of memory` → coba ulang tahap itu dengan konfigurasi lebih ringan (misalnya compute type int8), jika gagal `OUT_OF_MEMORY`.
- Saat sesi live aktif (penanda di Redis `sinora:live:active`), worker batch menunda mengambil job baru.

### R5.10 Transkrip live (KF-05, KNF-12)
- Endpoint WebSocket `/v1/live` sesuai B6.3; verifikasi JWT.
- VAD (Silero) + buffer bergulir; model ringan (misalnya faster-whisper small atau turbo int8). Kirim `partial` setiap ±1 detik, `final` saat jeda bicara ≥ 700 ms.
- Target jeda ≤ 10 detik. Jika beban tinggi, turunkan ukuran model lewat konfigurasi.
- Alternatif implementasi: bungkus pustaka streaming open-source (misalnya berbasis SimulStreaming) selama **protokol ke browser tetap B6.3**.

### R5.11 Saran nama pembicara (M4, opsional)
- LLM memindai sapaan dan perkenalan ("baik, Pak Kabid", "saya dari bidang verifikasi") dengan bukti segmen, dicocokkan ke `participants` bila ada. Hasil ke `speakers[].suggested_name`. Tidak pernah otomatis diterapkan; notulis yang mengonfirmasi.
- **Tidak ada** penyimpanan sidik suara (data biometrik) tanpa keputusan tim dan persetujuan tertulis.

### R5.12 Mode mock (M0, prioritas untuk A)
- `SINORA_AI_MODE=mock`: `POST /v1/jobs` langsung membuat job yang berpindah tahap setiap 3 detik, mengirim callback bertanda tangan, lalu `/result` mengembalikan `contracts/fixtures/ai_result.example.json` dengan `job_id` dan `meeting_id` diganti.
- WebSocket mock mengirim `partial`/`final` dari naskah tetap setiap 2 detik.
- Mock tidak membutuhkan GPU dan tidak mengimpor torch (impor malas) supaya image mock kecil.

## R6. Konfigurasi (`configs/default.yaml`)

```yaml
device: cuda
stt:
  model: large-v3-turbo
  compute_type: int8_float16
  beam_size: 5
  vad_filter: true
  prompt_max_terms: 40
diarization:
  pipeline: pyannote/speaker-diarization   # isi id model persis yang dipakai
  min_speakers: null
  max_speakers: null
llm:
  provider: ollama
  model: qwen3.5:9b                        # isi tag persis
  num_ctx: 8192
  temperature: 0
  keep_alive: 0
embedding:
  model: BAAI/bge-m3
  device: cpu
segment:
  window_s: 60
  min_topic_min: 3
  max_topic_min: 15
  opening_minutes: 8
  merge_threshold: 0.85
extract:
  window_min: 6
  overlap_min: 1
  quote_max_words: 20
  dedup_threshold: 0.9
validate:
  fuzzy_threshold: 85
live:
  model: small
  compute_type: int8
  partial_interval_ms: 1000
  final_silence_ms: 700
limits:
  max_duration_min: 240
```

Semua nilai dapat ditimpa berkas kandidat di `configs/candidates/` (KNF-27). CLI dan worker menerima `--config`.

## R7. CLI untuk evaluasi (dipakai C)

```
sinora-ai doctor
sinora-ai run --audio rekaman.wav --meta meta.json --out hasil.json [--config configs/candidates/x.yaml] [--stages normalize,transcribe,diarize]
sinora-ai stage extract --input stage_segment.json --out stage_extract.json --config ...
```

- `meta.json` = bagian `meeting`, `glossary`, `options` dari B6.2.
- `--stages` berhenti setelah tahap terakhir yang diminta dan tetap menulis checkpoint, supaya C bisa mengevaluasi STT dan diarisasi tanpa LLM.
- Keluaran menyertakan `timings_ms` dan versi model di `models`.

## R8. Rencana kerja per pekan

### M0 · Pekan 2 (25 Sep s.d. 1 Okt)
- [ ] Rapat kontrak (T2): periksa draf di `contracts/` (OpenAPI, 5 skema, fixture), sepakati perubahan, sahkan sebagai v1.0 di `CHANGELOG.md`.
- [ ] Rekam `contracts/fixtures/sample_meeting_30s.wav` (rekaman tim, berizin); perluas fixture bila perlu.
- [ ] Skeleton `services/ai` + FastAPI `/v1/health` + **mode mock** lengkap (R5.12).
- [ ] ruff, mypy, pytest dasar hijau di CI.
- **Selesai jika:** A bisa memanggil mock dari web lokal dan menerima callback.

### M1 · Pekan 3 (2 s.d. 8 Okt)
- [ ] `Dockerfile` (untuk C), `gpu.py`, `config.py`, RQ worker, orchestrator dengan checkpoint dan callback.
- [ ] `normalize` + `transcribe` + CLI `run --stages normalize,transcribe`.
- **Selesai jika:** rekaman 10 menit menghasilkan segmen bercap waktu.

### M1 · Pekan 4 (9 s.d. 15 Okt)
- [ ] `diarize` + `align` + label + sample; CLI hingga `diarize` untuk C (T8 tahap 1).
- [ ] Unit test `align` dengan data sintetis (pergantian pembicara di tengah segmen).

### M1 · Pekan 5 (16 s.d. 22 Okt)
- [ ] `clean`, `segment` (dengan agenda dulu), `extract` v0, `merge`, `validate`.
- [ ] `AiResult` lengkap tervalidasi skema; CLI lengkap untuk C (T8 tahap 2).
- [ ] `timings_ms` terisi. Ukur waktu rekaman 60 menit di RTX 3060.
- **Selesai jika:** rekaman simulasi 30 menit menghasilkan `AiResult` valid dengan bukti.

### M2 · Pekan 6 (23 s.d. 29 Okt)
- [ ] REST asli (non-mock) di balik antrean; Hari Integrasi bersama A (T7).
- [ ] Retry dari tahap terakhir (KF-21); kode galat B6.2.
- [ ] Terima laporan benchmark C (T9) dan tetapkan model di ADR-002 bersama C.

### M2 · Pekan 7 (30 Okt s.d. 5 Nov)
- [ ] `compose` + cek fakta baru; butir pembukaan dan penutup.
- [ ] Perbaikan kualitas dari umpan balik integrasi pertama.

### M3 · Pekan 8 (6 s.d. 12 Nov): MVP
- [ ] Stabilitas: 5 rekaman berturut-turut tanpa OOM; waktu proses dicatat.
- [ ] Siapkan rekaman demo yang sudah diproses sebagai cadangan.

### M4 · Pekan 9 s.d. 11 (13 Nov s.d. 3 Des)
- [ ] Segmentasi tanpa agenda (KF-22) lengkap: pseudo-agenda dari pembukaan, TextTiling, judul topik.
- [ ] Server live WebSocket asli (KF-05, KNF-12).
- [ ] Glosarium di prompt STT (KF-13) + uji dampaknya bersama C.
- [ ] Saran nama pembicara (R5.11).
- [ ] Optimasi menuju KNF-13 (≤ 20 menit untuk 60 menit rekaman).

### M5 · Pekan 12 s.d. 13 (4 s.d. 17 Des)
- [ ] Perbaikan berbasis hasil evaluasi C (WER, DER, recall keputusan, halusinasi).
- [ ] Bekukan prompt dan konfigurasi versi rilis; catat di `contracts/CHANGELOG.md` dan ADR.

### M6 · Pekan 14 (18 s.d. 24 Des)
- [ ] Dokumentasi teknis layanan AI (arsitektur, konfigurasi, cara ganti model) untuk `docs/` lewat PR ke C.
- [ ] Siapkan demo Expo **dengan internet dimatikan**.

## R9. Pengujian

- **Unit (tanpa GPU):** `align`, `clean`, `merge`, `validate`, segmentasi pada embedding tiruan, parser keluaran LLM, verifikasi HMAC dan JWT, mode mock.
- **Kontrak:** hasil CLI divalidasi terhadap skema di setiap tes integrasi.
- **Integrasi (`@pytest.mark.gpu`):** audio 30 detik end-to-end; dijalankan lokal, dilewati di CI.
- **Regresi prompt:** simpan 5 transkrip pendek + keluaran yang diharapkan (jenis section dan bukti); jalankan setiap mengubah prompt.
- ruff, mypy (strict pada `schemas.py` dan `pipeline/`), pytest wajib lulus.

## R10. Titik tunggu khusus kamu

| Menunggu | Dari | Kapan | Yang dikerjakan sambil menunggu |
|---|---|---|---|
| Repo | C | Hari 1 M0 | Uji faster-whisper dan pyannote di luar repo |
| Kesepakatan kontrak | A, C | Hari 2 M0 | Draf skema |
| Laporan benchmark model | C | Akhir Pekan 6 | Kandidat default di `default.yaml` |
| Rekaman simulasi berlabel | C | Pekan 4 s.d. 5 | Rekaman internal tim dan data publik |
| Umpan balik UAT | C | Pekan 12 | Optimasi kinerja |

**Berbagi GPU dengan C:** C menjalankan benchmark data lokal di PC kamu pada malam hari. Sediakan akses (misalnya Tailscale) dan jangan menjalankan pelatihan atau uji berat pada jam yang sudah dipesan di issue `gpu-schedule`.

## R11. Prompt Claude Code yang disarankan

**Awal sesi:** tidak perlu memperkenalkan peran lagi karena `CLAUDE.local.md` (salinan `docs/roles/claude-local/CLAUDE.local.B.md`) sudah dimuat otomatis. Cukup mulai dengan skill:
```
/mulai-tugas <nomor issue atau kutip poin checklist dari ROLE_B_AI.md>
```
Jika skill belum tersedia, tulis: "Baca bagian terkait di docs/roles/ROLE_B_AI.md, buat branch, susun rencana, lalu tunggu persetujuan saya." 

**Contoh tugas M0:**
```
Buat mode mock layanan AI sesuai R5.12 dan kontrak B6.2 dan B6.3: FastAPI /v1/health, /v1/jobs,
/v1/jobs/{id}, /v1/jobs/{id}/result, /v1/jobs/{id}/retry, callback bertanda tangan HMAC-SHA256,
serta WebSocket /v1/live dengan verifikasi JWT HS256. Hasil diambil dari
contracts/fixtures/ai_result.example.json. Tulis pytest untuk HMAC, JWT, dan urutan tahap.
Branch ai/mock-mode, jalankan ruff, mypy, pytest, lalu buka PR.
```

**Contoh tugas Pekan 5:**
```
Implementasikan pipeline/extract.py sesuai R5.6 memakai Ollama dengan format JSON schema
ExtractionOutput, temperature 0, jendela 6 menit overlap 1 menit. Tulis prompts/extract_v1.md
dengan aturan keputusan vs usulan dan larangan menebak. Tambahkan tes regresi prompt dengan
transkrip di tests/data/. Pastikan hasil akhir lolos validasi ai_result.schema.json.
```

## R12. Definition of Done

- Keluaran lolos validasi `ai_result.schema.json`; aturan semantik B6.4 terpenuhi.
- Tahap dapat dilanjutkan dari checkpoint; kode galat sesuai kontrak.
- Tidak ada panggilan jaringan ke layanan AI eksternal (periksa dengan menjalankan tanpa internet).
- VRAM dilepas setelah setiap tahap; tercatat di log.
- Tes unit lulus; tes GPU lulus lokal; ruff dan mypy bersih.
- Perubahan prompt disertai hasil tes regresi di deskripsi PR.

---

## Bagian Bersama (sama persis di ketiga panduan)

> Bagian ini identik di panduan Orang A, B, dan C. Jika ada perubahan kontrak, ubah di `contracts/` lewat PR dan perbarui bagian ini di ketiga file.

### B1. Ringkasan proyek

SINORA (Sistem Notulensi Rapat Otomatis) adalah aplikasi web untuk Brida Kota Makassar yang mengubah rekaman rapat luring menjadi notula dinas bertanda tangan. Alurnya: notulis membuat rapat, mengunggah (atau merekam) audio langsung ke layanan AI, AI lokal melakukan diarisasi lalu transkripsi, dan menyusun **narasi Jalannya Rapat** bernomor kronologis yang setiap paragrafnya tertaut ke segmen transkrip sumber, beserta rincian terstruktur. Notulis meninjau dan menyunting, lalu **menyalin teks** ke kolom "Catatan Notulensi / Jalannya Rapat" di SIGAP atau **mengekspor PDF mandiri** bertanda tangan notulis (pimpinan opsional).

Lingkup (rapat mitra 2, 25 September 2026): SIGAP sudah menangani info rapat, undangan, daftar hadir, dokumentasi, dan PDF gabungan. **SINORA hanya mengisi kolom jalannya rapat**; undangan, daftar hadir, dan dokumentasi tidak dibangun di SINORA. Web berjalan di shared hosting (ADR-003) dan layanan AI di mesin GPU terpisah lewat HTTPS. Lihat `docs/mitra/2026-09-25_rapat-mitra-2.md`.

Acuan utama: `docs/srs/SRS_SINORA_v0.3_draf.docx` dengan revisi 0.4 di `docs/srs/SRS_SINORA_v0.3.md` dan `docs/srs/kebutuhan.md` (kebutuhan KF-01 s.d. KF-24 dan KNF-01 s.d. KNF-29; KF-18 ditunda). Setiap tugas di panduan ini merujuk ID kebutuhan tersebut.

Prinsip yang tidak boleh dilanggar:

1. **Tidak ada layanan AI pihak ketiga.** Audio, transkrip, dan notula hanya diproses di server sendiri (BT-02, KNF-01). Termasuk: jangan pakai Web Speech API browser.
2. **Setiap paragraf narasi dan butir notula wajib punya bukti** (segmen + kutipan persis) atau ditandai untuk dikonfirmasi notulis (KF-11, KNF-21). Tidak ada fakta baru di luar transkrip.
3. **AI hanya menyusun draf; manusia memutuskan.** Notula tidak bisa disalin sebagai final, ditandatangani, atau diekspor selama ada paragraf atau butir bertanda yang belum dikonfirmasi.
4. **Data rapat asli Brida tidak boleh keluar dari perangkat tim** (tidak ke Colab, tidak ke Git, tidak ke cloud).

### B2. Tim dan kepemilikan

| Kode | Peran | Fokus | GitHub |
|---|---|---|---|
| **A** | Web Engineer | Aplikasi Laravel: autentikasi, rapat, unggah dan perekaman ke AI, editor Jalannya Rapat, salin teks, tanda tangan, PDF DomPDF, API baca-saja | @Deryl7 |
| **B** | AI Engineer | Layanan AI Python: unggah dan playback audio, diarisasi, transkripsi, segmentasi topik, ekstraksi, narasi, validasi sumber, transkrip live | @Ikrar06 |
| **C** | Platform, Data, dan QA Engineer | Repo, lingkungan dev dan mirip shared hosting, CI, dataset dan evaluasi, templat PDF, halaman verifikasi, modul admin, dokumentasi, gladi dan UAT | @Yanxe01 |

Kepemilikan path (dipaksakan lewat `.github/CODEOWNERS`):

| Path | Pemilik | Catatan |
|---|---|---|
| `apps/web/**` | A | kecuali baris di bawah |
| `apps/web/resources/views/pdf/**` | C | Templat PDF notula |
| `apps/web/resources/views/verify/**`, `apps/web/app/Http/Controllers/VerificationController.php` | C | Halaman verifikasi publik (UC-10) |
| `apps/web/app/Livewire/Admin/**`, `apps/web/resources/views/livewire/admin/**` | C | Modul admin (UC-12, UC-13) |
| `apps/web/app/Models/GlossaryTerm.php`, `apps/web/app/Models/AppSetting.php`, `apps/web/app/Support/Settings.php` | C | Glosarium dan pengaturan |
| `apps/web/database/migrations/*glossary*`, `*app_settings*` | C | Migrasi milik C |
| `apps/web/app/Console/Commands/PurgeRecordings.php` | C | Retensi audio (KNF-07) lewat `DELETE /v1/uploads/{id}` |
| `apps/web/routes/admin.php`, `apps/web/routes/verify.php` | C | Didaftarkan sekali oleh A di `bootstrap/app.php` |
| `e2e/**` | C | Tes end-to-end Playwright |
| `services/ai/**` | B | Termasuk `services/ai/Dockerfile` |
| `contracts/**` | A **dan** B | Wajib disetujui A dan B |
| `eval/**`, `infra/**`, `docs/**`, `.github/**`, file root | C | |

Aturan: **jangan mengubah file milik orang lain.** Jika perlu, buka issue atau minta lewat PR kecil yang di-review pemiliknya.

### B3. Struktur repo

```
sinora/
├── CLAUDE.md                  # aturan bersama untuk Claude Code (selalu dimuat)
├── CLAUDE.local.md            # PRIBADI, tidak di-commit: peran kamu (salin dari docs/roles/claude-local/)
├── README.md
├── .claude/
│   ├── rules/                 # aturan per folder, dimuat otomatis saat Claude membuka file terkait
│   └── skills/                # alur kerja: /mulai-tugas, /siap-pr
├── .github/
│   ├── CODEOWNERS
│   ├── pull_request_template.md
│   ├── ISSUE_TEMPLATE/
│   └── workflows/             # ci-web.yml, ci-ai.yml, ci-contracts.yml
├── apps/
│   └── web/                   # Laravel (A, sebagian C)
├── services/
│   └── ai/                    # Python FastAPI + worker (B)
├── contracts/                 # kontrak antarkomponen (A + B), sumber kebenaran
│   ├── README.md, CHANGELOG.md, validate.sh
│   ├── openapi/ai-service.yaml
│   ├── schemas/               # ai_job_request, ai_job_status, ai_result, ai_token_claims, upload_*, live_messages, notula_pdf_data
│   └── fixtures/              # contoh valid tiap skema (+ sample_meeting_30s.wav, dibuat B)
├── eval/                      # dataset, anotasi, skrip evaluasi (C)
├── e2e/                       # tes end-to-end Playwright (C)
├── infra/                     # compose dev, lingkungan mirip shared hosting, env contoh, backup (C)
│   ├── docker-compose.yml     # profil dev dan shared-hosting-like (tanpa volume bersama)
│   ├── docker-compose.gpu.yml # layanan AI di mesin GPU
│   ├── docker/                # web.Dockerfile (PHP + ekstensi, tanpa Chromium/Node/ffmpeg)
│   ├── env/.env.example
│   └── scripts/
└── docs/                      # SRS, SDD, ADR, panduan pengguna (C koordinator)
    ├── srs/                   # SRS .docx (resmi), SRS .md (untuk Claude Code), kebutuhan.md (indeks)
    ├── sdd/
    ├── adr/                   # ADR-001 stack, ADR-002 model, ADR-003 shared hosting
    ├── mitra/                 # catatan rapat mitra (tanpa tangkapan layar dan transkrip)
    ├── integrasi-sigap.md     # opsi integrasi ke SIGAP
    ├── roles/                 # tiga panduan ini + README cara kerja + templat CLAUDE.local.md
    └── manual/
```

### B4. Stack dan versi (ADR-001, diperbarui ADR-002 dan ADR-003)

| Area | Pilihan | Alasan singkat |
|---|---|---|
| Web | PHP 8.3+, Laravel versi stabil terbaru, Livewire 3 + Alpine.js, Tailwind (aset Vite dibangun sebelum rilis) | Selaras dengan SIGAP (Laravel) dan bisa dipasang di shared hosting (BT-01, ADR-003) |
| Target deploy web | Shared hosting: PHP + MySQL, cron `schedule:run` tiap menit. **Tanpa** Node, Chromium, ffmpeg, Redis, Docker, atau GPU di host web | Infrastruktur mitra (rapat mitra 2, IS-09) |
| Basis data | MySQL 8 | Umum dipakai aplikasi Laravel pemda; dapat diganti PostgreSQL bila SIGAP memakai PostgreSQL (IS-03) |
| Antrean, cache, sesi web | Driver `database` Laravel | Tidak ada Redis di shared hosting |
| Antrean AI | Redis + RQ di mesin GPU (hanya layanan AI) | Worker GPU satu proses |
| Audio | Browser mengunggah bertahap langsung ke layanan AI (kontrak 2.0); AI membuat MP3 pemutar | Tidak ada ffmpeg dan volume bersama di web |
| PDF | `barryvdh/laravel-dompdf` | Tanpa Chromium; teks PDF dapat dicari (KA-08); templat memakai tabel |
| QR | `chillerlan/php-qrcode` (keluaran PNG untuk DomPDF) | Ringan, tanpa layanan eksternal |
| Tanda tangan | `signature_pad` (JS) | Kanvas tanda tangan notulis (KF-14) |
| Pemutar audio | `wavesurfer.js` dengan sumber playback AI | Bentuk gelombang + seek presisi untuk grounding |
| Auth browser → AI | JWT HS256 dari web (`firebase/php-jwt`), 15 menit | Browser memanggil AI langsung (B6.2) |
| API | Laravel Sanctum, satu endpoint baca-saja (KF-17) | Webhook (KF-18) ditunda |
| Audit | `spatie/laravel-activitylog` | KNF-08 |
| AI service | Python 3.11+, FastAPI, RQ, `uv` untuk dependensi | |
| Pola pipeline | Diarize-then-transcribe (ADR-002) | Batas pembicara bersih untuk narasi |
| ASR batch | `faster-whisper` + Whisper large-v3-turbo `int8_float16`; penantang Qwen3-ASR-1.7B | ADR-002, antarmuka `AsrEngine` |
| Diarisasi | `pyannote.audio` + `speaker-diarization-community-1` | Unduh sekali dengan token HF, lalu offline |
| VAD | Silero VAD | Gerbang hening/derau sebelum ASR, juga untuk live |
| LLM | Ollama, Qwen3.5-9B Q4 (`think=false`, `num_ctx` 16k); penantang Gemma 4 12B, SEA-LION v4 8B | Structured output JSON schema, `keep_alive: 0` |
| ASR live | faster-whisper `small` + Silero VAD; penantang Qwen3-ASR-0.6B | Pratinjau ringan (KF-05) |
| Embedding | `sentence-transformers` (BGE-M3 atau multilingual-e5) di CPU | Segmentasi topik dan deduplikasi |
| Evaluasi | `jiwer` (WER), `pyannote.metrics` (DER), `nltk` (Pk, WindowDiff) + penilaian narasi | |
| Deploy AI | Docker Compose + NVIDIA Container Toolkit di mesin GPU; demo lewat tunnel HTTPS | ADR-003, KNF-26 |

### B5. Konvensi Git dan PR

- **Alur:** GitHub Flow. `main` selalu bisa dijalankan. Branch dilindungi: wajib PR, minimal 1 review dari pemilik path, CI hijau.
- **Nama branch:** `web/<topik>`, `ai/<topik>`, `plat/<topik>`, `eval/<topik>`, `contract/<topik>`. Contoh: `web/recorder-chunk-upload`.
- **Commit:** Conventional Commits. `feat(web): ...`, `fix(ai): ...`, `chore(infra): ...`, `docs: ...`, `test(eval): ...`. Cantumkan ID kebutuhan jika relevan: `feat(web): editor autosave (KNF-17)`.
- **PR kecil:** target di bawah 400 baris perubahan. Satu PR satu tujuan.
- **Template PR** berisi: ringkasan, ID KF/KNF, cara uji, tangkapan layar (untuk UI), dampak ke kontrak (ya/tidak).
- **Issue dan board:** semua tugas jadi issue di GitHub Projects dengan label `peran:A|B|C`, `kf:KF-xx`, `milestone:M0..M5`. Kolom: Backlog, Pekan Ini, Dikerjakan, Review, Selesai.
- **Rahasia:** `.env`, token Hugging Face, kunci, audio, dan model **tidak pernah** masuk Git.
- **Review:** PR di-review dalam 24 jam. Jika pemilik path berhalangan, reviewer cadangan boleh menyetujui untuk file non-kontrak.

### B6. Kontrak antarkomponen (versi 2.0)

Sumber kebenaran: folder `contracts/` (versi 2.0.0, lihat `contracts/CHANGELOG.md`). Bagian ini ringkasannya; jika berbeda, file di `contracts/` yang berlaku. Validasi semua fixture dengan `contracts/validate.sh`.

#### B6.1 Layanan, lokasi, dan penyimpanan (tanpa volume bersama)

Web dan layanan AI berjalan di mesin berbeda dan **tidak berbagi volume**. Web ditargetkan ke shared hosting pemerintah (ADR-003): PHP + MySQL saja, tanpa ffmpeg, Redis, Node, Chromium, Docker, atau GPU. Layanan AI berjalan di mesin GPU dan diakses lewat HTTPS.

| Layanan | Lokasi | Pemilik | Keterangan |
|---|---|---|---|
| `web` | shared hosting (dev: compose) | A (kode), C (lingkungan) | Laravel; queue dan cache/session memakai driver `database` |
| `web-queue` | cron shared hosting | A, C | `php artisan schedule:run` tiap menit; scheduler menjalankan `queue:work --stop-when-empty` |
| `mysql` | shared hosting | C | |
| `ai-api` | mesin GPU | B | FastAPI: REST, unggah bertahap, playback, WebSocket live |
| `ai-worker` | mesin GPU | B | Worker pemrosesan, satu proses, memegang GPU |
| `redis` | mesin GPU | B | Hanya untuk antrean AI; web tidak memakai Redis |
| `ollama` | mesin GPU | B, C | Hanya diakses `ai-worker` |

Penyimpanan:
- **Audio** (asli, hasil normalisasi, MP3 pemutar) hanya ada di sisi AI, di `SINORA_AI_DATA_DIR`. Web menyimpan `recordings.ai_upload_id`, bukan berkas.
- **Checkpoint dan hasil** pekerjaan ada di sisi AI; web mengambil hasil lewat `GET /v1/jobs/{id}/result` dan menyimpannya di MySQL.
- **Tanda tangan dan PDF** disimpan web di disk lokal `storage/app/private` dan hanya diakses lewat signed URL 15 menit.

Variabel lingkungan:

| Variabel | Dipakai | Contoh |
|---|---|---|
| `APP_URL` | web, AI (satu-satunya origin CORS) | `https://sinora.example.go.id` |
| `AI_SERVICE_URL` | web (server ke AI) | `https://ai.example.go.id` |
| `AI_PUBLIC_URL` | web (dikirim ke browser untuk unggah, playback, dan `wss://.../v1/live`) | `https://ai.example.go.id` |
| `AI_SHARED_SECRET` | web, AI | string acak 64 karakter |
| `AI_CALLBACK_URL` | web (dikirim ke AI) | `https://sinora.example.go.id/api/internal/ai/callback` |
| `SINORA_AI_MODE` | AI | `real` atau `mock` |
| `SINORA_AI_DATA_DIR` | AI saja | `/var/lib/sinora-ai` |

#### B6.2 REST API layanan AI (pemilik B, klien A)

Spesifikasi lengkap: `contracts/openapi/ai-service.yaml`.

**Autentikasi**
- Server web → AI: `Authorization: Bearer <AI_SHARED_SECRET>`.
- Browser → AI: JWT HS256 dengan kunci `AI_SHARED_SECRET`, klaim `{ "sub": meeting_id, "scope": "upload" | "live" | "playback", "exp": ... }` (`contracts/schemas/ai_token_claims.schema.json`). Masa berlaku **paling lama 15 menit** untuk semua scope.
- Web menerbitkan token lewat endpoint internal miliknya, `POST /meetings/{meeting}/ai-token` (sesi + CSRF, cek hak atas rapat), isi `{ "scope": "upload" }`, respons `{ "token": "...", "expires_at": "...", "ai_url": "<AI_PUBLIC_URL>" }`.
- Token kedaluwarsa dijawab `401` dengan `error.code = "token_expired"`. Klien meminta token baru lalu mengulang permintaan terakhir. Unggahan dilanjutkan tanpa mengulang bagian yang sudah diterima.
- Token dikirim di header `Authorization: Bearer <jwt>`, kecuali playback dan WebSocket live yang memakai `?token=<jwt>`.
- CORS layanan AI hanya mengizinkan origin `APP_URL`.

| Metode | Path | Auth | Fungsi |
|---|---|---|---|
| `GET` | `/v1/health` | - | `{ "status": "ok", "mode": "real|mock", "device": "cuda|cpu", "version": "..." }` |
| `POST` | `/v1/uploads` | JWT `upload` | Mulai unggahan `{meeting_id, filename, mime, size_bytes|null}` → `UploadStatus` (`part_size_bytes: 8388608`) |
| `GET` | `/v1/uploads/{id}` | JWT `upload` | `UploadStatus`, termasuk `received_parts` untuk melanjutkan |
| `PUT` | `/v1/uploads/{id}/parts/{n}` | JWT `upload` | Bagian biner ke-n (mulai 1, maks 8 MiB), idempoten |
| `POST` | `/v1/uploads/{id}/complete` | JWT `upload` | `{total_parts}` → gabung, ffprobe, tolak lebih dari 4 jam, `status: ready`, `duration_ms`, `sha256` |
| `GET` | `/v1/uploads/{id}/playback?token=` | JWT `playback` | MP3 64 kbps hasil konversi AI, mendukung `Range`; `409 playback_not_ready` sebelum `playback_ready` |
| `DELETE` | `/v1/uploads/{id}` | secret | Hapus audio dan turunannya (retensi). Hasil teks tetap |
| `POST` | `/v1/jobs` | secret | Membuat pekerjaan dari unggahan `ready`. Respons `202 { "job_id": "...", "status": "queued" }` |
| `GET` | `/v1/jobs/{job_id}` | secret | Status pekerjaan |
| `GET` | `/v1/jobs/{job_id}/result` | secret | `AiResult` 2.0 (hanya jika `status = succeeded`) |
| `POST` | `/v1/jobs/{job_id}/retry` | secret | Lanjutkan dari tahap terakhir yang berhasil (KF-21). Respons `202` |

Alur unggah berkas (KF-06) dan perekaman (KF-04) memakai mekanisme yang sama:
1. Browser minta token `upload` ke web, lalu `POST /v1/uploads`. Web mencatat `upload_id` di tabel `recordings`.
2. Browser mengirim bagian berurutan `PUT .../parts/1..n`. Perekaman browser mengirim bagian saat perekaman berjalan dengan `size_bytes: null`; antrean bagian disimpan di IndexedDB agar tahan putus jaringan.
3. Jika token kedaluwarsa atau koneksi putus: minta token baru, `GET /v1/uploads/{id}`, kirim ulang hanya bagian yang belum ada di `received_parts`.
4. `POST .../complete`, lalu browser memberi tahu web (`upload_id`, `duration_ms`, `sha256`). Web mengirim `POST /v1/jobs`.

Isi `POST /v1/jobs`:

```json
{
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "upload_id": "upl_01J8Z6R2M4QWERTY",
  "language": "id",
  "meeting": {
    "title": "Rapat Koordinasi Verifikasi Berkas Inovasi",
    "date": "2026-09-21",
    "agenda": "1. Verifikasi berkas inovasi\n2. Pembagian tim verifikator per OPD",
    "participants": ["Kepala Bidang", "Sekretaris", "Staf Verifikasi"],
    "participants_summary": "Kepala Bidang dan staf verifikasi"
  },
  "glossary": [{ "term": "Brida", "note": "Badan Riset dan Inovasi Daerah" }],
  "options": { "min_speakers": null, "max_speakers": null },
  "callback_url": "https://sinora.example.go.id/api/internal/ai/callback"
}
```

`agenda`, `participants`, dan `participants_summary` boleh `null`. Jika `agenda` null, AI menyusun kerangka topik sendiri (KF-22). Glosarium dipakai di tahap `clean` untuk koreksi istilah, bukan sebagai prompt ASR.

Status pekerjaan (`GET /v1/jobs/{job_id}` dan isi callback):

```json
{
  "job_id": "job_7f3c2a",
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "status": "running",
  "stage": "transcribe",
  "progress": 0.35,
  "error": null,
  "started_at": "2026-10-20T08:01:02Z",
  "finished_at": null
}
```

- `status`: `queued` | `running` | `succeeded` | `failed`
- `stage` (urutan saat ini): `normalize` → `diarize` → `transcribe` → `clean` → `segment` → `extract` → `compose` → `validate` → `done`. **Web menampilkan tahap berdasarkan nilai `stage` yang diterima, bukan posisi tetap**, sehingga tahap baru tidak merusak tampilan.
- `error`: `null` atau `{ "code": "...", "message": "...", "stage": "..." }`. Kode pekerjaan: `AUDIO_NOT_FOUND`, `AUDIO_DECODE_FAILED`, `AUDIO_TOO_LONG`, `STT_FAILED`, `DIARIZATION_FAILED`, `LLM_UNAVAILABLE`, `LLM_INVALID_OUTPUT`, `OUT_OF_MEMORY`, `INTERNAL`. Kode galat HTTP memakai huruf kecil (`token_expired`, `upload_not_ready`, dan seterusnya; daftar di OpenAPI).

**Callback AI ke web:** `POST {callback_url}` setiap pergantian tahap dan saat selesai atau gagal. Isi = objek status + `"event": "job.progress" | "job.succeeded" | "job.failed"`. Header `X-Sinora-Signature: sha256=<HMAC-SHA256(body, AI_SHARED_SECRET)>`, wajib diverifikasi web. Callback bersifat best effort; web juga melakukan polling `GET /v1/jobs/{id}` lewat scheduler sebagai cadangan. **Hasil tidak dikirim lewat callback**; web mengambilnya dari `/result`.

#### B6.3 WebSocket transkrip live (pemilik B, klien A)

- Token: JWT scope `live` dari endpoint token web (masa berlaku paling lama 15 menit). Token hanya diperiksa saat koneksi dibuka.
- Browser membuka `wss://<AI_PUBLIC_URL>/v1/live?token=<jwt>`. Layanan AI menolak `Origin` selain `APP_URL`.
- Browser → server: frame **biner** PCM 16-bit little-endian, 16 kHz, mono, 250 ms per frame (8000 byte). Pesan teks kontrol: `{"type":"stop"}`.
- Server → browser (JSON): `{"type":"ready"}`, `{"type":"partial",...}`, `{"type":"final",...}`, `{"type":"error","code":"...","message":"..."}`.
- Rekaman resmi tetap dikirim lewat `/v1/uploads` secara paralel. Transkrip live hanya pratinjau dan **tidak disimpan** sebagai transkrip resmi; transkrip resmi dihasilkan pekerjaan batch.
- Skema pesan: `contracts/schemas/live_messages.schema.json`.

#### B6.4 Skema `AiResult` 2.0 (pemilik B, klien A dan C)

File: `contracts/schemas/ai_result.schema.json`. Contoh lengkap: `contracts/fixtures/ai_result.example.json` (28 segmen, 11 butir, 8 paragraf narasi).

| Field | Isi |
|---|---|
| `schema_version` | `"2.0"` |
| `job_id`, `meeting_id` | string |
| `audio.duration_ms` | integer |
| `models` | `{stt, diarization, llm, embedding?}` nama model yang dipakai |
| `speakers[]` | `{label: "SPK_n", talk_time_ms, sample: {start_ms, end_ms}, suggested_name}` |
| `segments[]` | `{id, start_ms, end_ms, speaker, text_raw, text_clean}` |
| `topics[]` | `{id: "Tn", title, start_ms, end_ms, source: agenda|detected}` |
| `items[]` | Rincian terstruktur: `{id: "In", section, topic_id, text, speakers[], evidence[], assignee, due_date, flagged, flag_reason}` |
| `narrative[]` | **Keluaran utama** untuk kolom Jalannya Rapat: `{no, text, evidence[], item_ids[], flagged, flag_reason}` |
| `timings_ms` | durasi per tahap, termasuk `compose` |
| `warnings[]` | string |

`evidence[]` = `{segment_id, quote}`. `flag_reason` = `null` | `evidence_not_found` | `evidence_empty` | `new_fact_in_text`.

Aturan semantik yang wajib dipatuhi B dan dipercaya A:

- `segments[].id` unik dan berurutan mulai 1; `start_ms` naik.
- Setiap `evidence[].segment_id` merujuk segmen yang ada dan `quote` disalin persis dari segmen itu.
- `flagged = true` jika tidak ada bukti valid atau teks memuat fakta di luar bukti. `flag_reason` menjelaskan sebabnya.
- `narrative[]` bernomor mulai 1, urut kronologis, bahasa baku orang ketiga, tanpa fakta baru. Paragraf pertama pembukaan ("Rapat dibuka oleh ..."), paragraf terakhir penutupan ("Rapat ditutup ...") jika terekam. Pola isi: pembukaan oleh pimpinan, pemaparan dan pembahasan, tanya jawab, kesepakatan tindak lanjut, penutupan.
- Teks narasi boleh memuat label `SPK_n`; web menggantinya dengan nama hasil pemetaan pembicara (fallback "Pembicara n").
- `narrative[].item_ids` merujuk `items[].id` yang ada; boleh kosong.
- `assignee` dan `due_date` hanya diisi jika diucapkan; selain itu `null`.
- `section = "usulan"` untuk usulan yang tidak disepakati; `keputusan` hanya untuk yang disepakati secara eksplisit.

Contoh satu paragraf narasi:

```json
{
  "no": 4,
  "text": "SPK_1 menyampaikan bahwa berkas yang masuk berjumlah 174 dan harus diverifikasi seluruhnya. SPK_2 mengusulkan perpanjangan tenggat selama satu minggu, tetapi rapat menyepakati verifikasi tetap diselesaikan paling lambat Jumat, 2 Oktober. SPK_2 akan menyiapkan daftar berkas.",
  "evidence": [
    { "segment_id": 13, "quote": "berkas yang masuk sudah seratus tujuh puluh empat" },
    { "segment_id": 14, "quote": "tenggatnya diperpanjang seminggu" },
    { "segment_id": 15, "quote": "kita tetap Jumat tanggal dua Oktober" }
  ],
  "item_ids": ["I2", "I6", "I5", "I9"],
  "flagged": false,
  "flag_reason": null
}
```

#### B6.5 Kontrak data templat PDF (pemilik: A menyiapkan data, C membuat templat)

PDF mandiri meniru halaman notula SIGAP dan dirender **DomPDF** (`barryvdh/laravel-dompdf`). View: `resources/views/pdf/notula.blade.php`. Data dikirim sebagai satu variabel `$doc` bertipe `App\Domain\Notulensi\Pdf\NotulaPdfData`. Bentuk JSON-nya: `contracts/schemas/notula_pdf_data.schema.json`, contoh: `fixtures/notula_pdf_data.example.json` dan `fixtures/notula_pdf_data.minimal.example.json`.

```php
final class NotulaPdfData {
    public function __construct(
        public array $instansi,          // ['nama', 'alamat', 'kop_baris' => string[], 'logo_kiri_data_uri' => ?string, 'logo_kanan_data_uri' => ?string]
        public array $rapat,             // ['judul', 'hari_tanggal', 'waktu', 'tempat', 'pimpinan' => ?string, 'peserta' => ?string, 'notulis']
        public array $jalannya_rapat,    // string[], tanpa nomor, label SPK_n sudah diganti nama
        public ?array $tindak_lanjut,    // [['teks', 'penanggung_jawab' => ?string, 'tenggat' => ?string]] atau null
        public array $tanda_tangan,      // [['peran' => 'notulis'|'pimpinan', 'label', 'nama', 'jabatan' => ?string, 'nip' => ?string,
                                         //   'gambar_data_uri', 'waktu']], notulis wajib, pimpinan opsional
        public string $tempat_tanggal_ttd, // 'Makassar, 25 September 2026'
        public ?array $verifikasi,       // ['kode', 'url', 'qr_png_data_uri'] atau null
        public array $meta,              // ['id_dokumen', 'versi' => int, 'dicetak_pada', 'halaman_total' => ?int]
    ) {}
}
```

Susunan halaman: kop (logo kiri, baris kop, logo kanan) → `NOTULA RAPAT` + nama acara → **A. KEGIATAN RAPAT** (Hari/Tanggal, Waktu, Tempat, Acara/Pembahasan, Pimpinan Rapat, Peserta Rapat, Notulis) → **B. PELAKSANAAN KEGIATAN** (daftar bernomor dari `jalannya_rapat`, lalu `tindak_lanjut` jika ada) → blok "Makassar, <tanggal> / Notulis Kegiatan," dengan tanda tangan, nama, jabatan (dan pimpinan jika ada) → footer QR (jika `verifikasi` tidak null) dan ID dokumen. Semua gambar berupa data URI; templat memakai tabel, tanpa flex/grid.

#### B6.6 Kunci pengaturan (pemilik C, dibaca A)

Dibaca lewat `App\Support\Settings::get(string $key, mixed $default = null)`. Sebelum C selesai (target M1), A memakai `config('sinora.*')` sebagai cadangan dengan kunci yang sama.

| Kunci | Tipe | Default |
|---|---|---|
| `instansi.nama` | string | `Badan Riset dan Inovasi Daerah Kota Makassar` |
| `instansi.alamat` | string | `""` |
| `instansi.kop_baris` | string[] | `["PEMERINTAH KOTA MAKASSAR", "BADAN RISET DAN INOVASI DAERAH"]` |
| `instansi.logo_kiri_path` | string\|null | `null` (logo pemerintah kota) |
| `instansi.logo_kanan_path` | string\|null | `null` (logo instansi) |
| `penandatangan.default` | string[] | `["notulis"]` (pimpinan opsional per rapat) |
| `retensi.audio_hari` | int\|null | `null` (tidak dihapus); jika diisi, web memanggil `DELETE /v1/uploads/{id}` |

#### B6.7 Status dan enum bersama

| Enum | Nilai |
|---|---|
| `meetings.status` | `scheduled`, `recording`, `processing`, `failed`, `draft_ready`, `awaiting_signature`, `final` |
| `minutes.status` | `draft`, `awaiting_signature`, `final` |
| `minute_items.section` | `jalannya_rapat`, `pembukaan`, `pokok_pembahasan`, `keputusan`, `tindak_lanjut`, `usulan`, `penutup` |
| `users.role` | `notulis`, `pimpinan`, `admin` |
| `signatures.role` | `notulis` (wajib), `pimpinan` (opsional) |
| `topics.source` | `agenda`, `detected`, `manual` |
| `recordings.upload_status` | `receiving`, `ready`, `failed`, `deleted` (cermin `UploadStatus.status`) |

`minute_items.section = jalannya_rapat` menyimpan `narrative[]` (urutan di kolom `position`, bukti di `evidence`); section lain menyimpan `items[]` sebagai tab Rincian. Enum `items[].section` di AiResult tidak memuat `jalannya_rapat`.

Pemetaan nama tabel ke ERD SRS: `meetings` = rapat (termasuk `participants_summary` = keterangan ringkas peserta), `recordings` = rekaman (menyimpan `ai_upload_id`, bukan berkas), `speakers` = pembicara, `transcript_segments` = segmen_transkrip, `minutes` = notula, `minute_items` = butir_notula (narasi dengan `section = jalannya_rapat`; tindak lanjut dengan `section = tindak_lanjut` beserta `assignee` dan `due_date`), `signatures` = tanda_tangan, `published_documents` = dokumen_final, `glossary_terms` = glosarium, `activity_log` = log_audit. Perbedaan ini dicatat di SDD.

#### B6.8 Proses perubahan kontrak

1. Buka PR ke `contracts/` dengan label `contract-change`, jelaskan alasan.
2. Perubahan **aditif** (field opsional baru, tahap baru) menaikkan versi minor (`2.0` → `2.1`) dan boleh langsung dipakai.
3. Perubahan **merusak** (hapus/ganti nama field, ubah makna) menaikkan versi mayor dan wajib disepakati di rapat mingguan.
4. Catat di `contracts/CHANGELOG.md`. Jalankan `contracts/validate.sh`; CI `ci-contracts.yml` menjalankan skrip yang sama.
5. Perbarui bagian B6 di ketiga panduan.

### B7. Jadwal, milestone, dan titik tunggu

Pekan mengikuti jadwal SRS (Pekan 1 dimulai 18 September 2026). Prioritas mengikuti revisi 0.4: **Wajib** = KF-01, 02, 03, 06, 07, 10, 12, 14, 15, 19, 24; **Tinggi** = KF-04, 08, 09, 11, 21, 22, 23; **Sedang** = KF-05, 13, 16, 17, 20. KF-18 ditunda. Jalur kritis penilaian mitra: **unggah → proses cepat → kualitas narasi → sunting → salin → PDF**.

| Milestone | Pekan (tanggal) | Isi | Tanda selesai |
|---|---|---|---|
| **M0 Fondasi** | Pekan 2 (25 Sep s.d. 1 Okt) | Repo, CODEOWNERS, CI dasar, kontrak 2.0 + fixture, compose dev tanpa volume bersama, skeleton web dan AI, mock AI (termasuk `/v1/uploads`) | Web lokal memanggil mock AI (unggah → job → hasil); CI hijau |
| **M1 Jalur masing-masing** | Pekan 3 s.d. 5 (2 s.d. 22 Okt) | Web: auth, rapat (KF-03), token AI, unggah langsung ke AI (KF-06), progres, editor Jalannya Rapat dari fixture, Salin Teks (KF-24). AI: modul uploads + playback, pipeline batch diarize-then-transcribe, narasi (`compose`). Platform: profil mirip shared hosting, benchmark STT/diarisasi, templat PDF DomPDF v0, admin pengguna | Tiap jalur didemokan terpisah |
| **M2 Integrasi** | Pekan 6 s.d. 7 (23 Okt s.d. 5 Nov) | Web memakai AI asli; PDF DomPDF end-to-end; tanda tangan notulis; uji di lingkungan mirip shared hosting | Rekaman nyata → narasi → salin → PDF bertanda tangan notulis |
| **M3 MVP + gladi** | Pekan 8 (6 s.d. 12 Nov) | Stabilisasi, demo MVP ke mitra, dan **gladi uji mitra**: unggah rekaman 60 menit, selesai ≤ 20 menit, sunting, salin, PDF. **Uji tempel:** kirim contoh teks hasil salin ke mitra, mitra menempelkannya ke kolom "Catatan Notulensi / Jalannya Rapat" di SIGAP dan mengirim balik PDF ekspornya untuk memastikan format nomor dan baris baru (IS-14) | Gladi lulus: 60 menit selesai ≤ 20 menit; teks tempel tampil benar di PDF SIGAP |
| **M4 Fitur lengkap** | Pekan 9 s.d. 11 (13 Nov s.d. 3 Des) | Perekaman browser (KF-04), grounding, pemetaan pembicara, topik, retry, tanda tangan pimpinan opsional, transkrip live (KF-05), QR (KF-16), admin lengkap | Semua KF Tinggi selesai |
| **M5 Evaluasi dan UAT** | Pekan 12 s.d. 13 (4 s.d. 17 Des) | API baca-saja (KF-17), evaluasi KNF-19 s.d. 22 dan kualitas narasi, UAT, uji kegunaan, **uji mitra dengan rekaman contoh**; skenario demo berakhir dengan mitra menempelkan hasil ke SIGAP di perangkatnya sendiri (tim tidak butuh akses SIGAP) | Laporan evaluasi + UAT + uji mitra |
| **M6 Serah terima** | Pekan 14 (18 s.d. 24 Des) | Dokumentasi, manual, video, Expo | Paket serah terima |

**Titik tunggu (dependensi) dan cara menghindarinya.** Tidak ada lagi ketergantungan volume bersama: web dan AI hanya terhubung lewat kontrak 2.0 (HTTP), sehingga keduanya dapat dikembangkan terhadap mock atau fixture.

| # | Siapa menunggu | Menunggu apa | Kapan | Selama menunggu, kerjakan |
|---|---|---|---|---|
| T1 | A, B | C membuat repo, CODEOWNERS, proteksi branch | Hari 1 M0 (selesai) | - |
| T2 | A, B, C | Pengesahan kontrak 2.0 (PR `contract-change`) | M0 | Skeleton di folder sendiri, bangun terhadap fixture 2.0 |
| T3 | A | Mock AI dari B, termasuk `/v1/uploads`, playback, dan JWT | Akhir M0 | `Http::fake()` + fixture; unggah ke stub lokal |
| T4 | C | Layout dasar Livewire dan model `User` dari A | Hari 3 M1 | Infra, CI, dataset |
| T5 | C | Migrasi `published_documents` dari A (untuk halaman verifikasi) | Akhir Pekan 3 | Templat PDF dengan fixture DTO |
| T6 | A | Templat PDF DomPDF v0 dari C | Pekan 5 | Templat placeholder milik A |
| T7 | A | Pipeline AI asli dari B | Pekan 6 | Mock mode dengan fixture |
| T8 | C | Modul ekstraksi dan narasi v0 dari B (untuk benchmark LLM) | Akhir Pekan 5 | Benchmark STT dan diarisasi, anotasi data |
| T9 | B | Laporan benchmark model dari C (finalisasi ADR-002) | Akhir Pekan 6 | Default ADR-002 di `configs/default.yaml` |
| T10 | Semua | UAT dan uji mitra butuh semua fitur Wajib | Pekan 12 | Siapkan skenario UAT dan gladi lebih awal |
| T11 | C | Dokumentasi API (Scribe) dari A | Pekan 13 | Manual pengguna |
| T12 | C | Akses GPU untuk benchmark | Pekan 3 s.d. 6 | Data publik: Kaggle/Colab GPU. Data Brida: PC RTX 3060 sesuai jadwal pakai dengan B |
| T13 | A, B | Profil compose mirip shared hosting dan `.env.example` 2.0 dari C | Akhir M0 | Jalankan web native dengan driver `database` |
| T14 | Semua | Kesediaan mitra untuk uji tempel (IS-14) dan rekaman contoh (IS-12) | Pekan 8 | Uji tempel internal ke `textarea` biasa |

**Jadwal pakai GPU (PC RTX 3060):** B memakai siang hari untuk pengembangan. C menjalankan benchmark data lokal pada malam hari lewat `tailscale ssh` atau langsung, dengan antrean skrip. Catat pemakaian di issue `gpu-schedule`.

**Ritme koordinasi:**
- Rapat mingguan 45 menit (hari disepakati): demo singkat per orang, status milestone, keputusan kontrak.
- Update harian singkat di grup: kemarin, hari ini, hambatan.
- **Hari Integrasi** di akhir M1, M2, M3: ketiganya menjalankan `main` terbaru bersama-sama.

### B8. Cara kerja dengan Claude Code

Semua orang menyimpan **ketiga** panduan di `docs/roles/` (supaya semua tahu pekerjaan orang lain), tetapi setiap orang hanya **menjalankan** panduannya sendiri. Claude Code mengetahui peranmu dari berkas pribadi `CLAUDE.local.md`.

**Yang dimuat otomatis oleh Claude Code:**

| Berkas | Kapan dimuat | Isi |
|---|---|---|
| `CLAUDE.md` (di-commit) | Setiap sesi | Aturan bersama, kepemilikan path, perintah |
| `CLAUDE.local.md` (pribadi, di-`.gitignore`) | Setiap sesi, milik kamu saja | Peranmu, path milikmu, milestone saat ini |
| `.claude/rules/*.md` (di-commit) | Saat Claude membuka file di folder terkait | Konvensi web, AI, kontrak, platform |
| `.claude/skills/*` (di-commit) | Saat dipanggil (`/mulai-tugas`, `/siap-pr`) | Alur kerja standar |

Panduan peran (±850 baris) **tidak** diimpor ke setiap sesi karena terlalu besar; Claude membacanya sesuai kebutuhan tugas. Panduan ini ditulis untuk engineer sekaligus menjadi spesifikasi yang bisa dirujuk Claude.

**Setup sekali per orang (setelah clone):**

```bash
cp docs/roles/claude-local/CLAUDE.local.<A|B|C>.md CLAUDE.local.md
claude            # buka Claude Code di root repo
/context          # pastikan CLAUDE.md dan CLAUDE.local.md tercantum di Memory files
```

**Alur harian:**

1. Pilih issue dari board (pekan berjalan, label peranmu).
2. Di Claude Code: `/mulai-tugas <nomor issue atau ID checklist>`. Claude membaca bagian panduan yang relevan, membuat branch, dan menyusun rencana untuk kamu setujui.
3. Kerjakan bersama Claude; periksa perubahan sebelum diterima.
4. `/siap-pr`: Claude menjalankan linter dan tes, commit, lalu membuka PR dengan template.
5. Minta review dari pemilik path terkait; merge setelah CI hijau.

Aturan yang harus dipatuhi Claude Code (juga tertulis di `CLAUDE.md`):

1. Hanya mengubah path milik peran di `CLAUDE.local.md`.
2. Tidak mengubah `contracts/` tanpa instruksi eksplisit berlabel `contract-change`.
3. Selalu kerja di branch; satu tugas satu branch.
4. Menulis tes; menjalankan linter dan tes terkait sebelum commit.
5. Tidak meng-commit `.env`, token, audio, model, atau data rapat.
6. Tidak memanggil layanan AI eksternal dari kode aplikasi.
7. Menanyakan dulu sebelum menambah dependensi besar atau mengubah arsitektur; mencatat keputusan di `docs/adr/`.
