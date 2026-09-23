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

SINORA (Sistem Notulensi Rapat Otomatis) adalah aplikasi web untuk Brida Kota Makassar yang mengubah rekaman rapat luring menjadi notula dinas bertanda tangan. Alurnya: notulis membuat rapat, merekam (atau mengunggah rekaman), AI lokal mentranskripsi, melakukan diarisasi, menyusun draf notula terstruktur yang setiap butirnya tertaut ke segmen transkrip sumber, lalu notulis meninjau, pimpinan rapat menandatangani, dan sistem menerbitkan PDF dengan kode QR verifikasi.

Acuan utama: `docs/srs/SRS_SINORA_v0.3_draf.docx` (kebutuhan KF-01 s.d. KF-23 dan KNF-01 s.d. KNF-29). Setiap tugas di panduan ini merujuk ID kebutuhan tersebut.

Prinsip yang tidak boleh dilanggar:

1. **Tidak ada layanan AI pihak ketiga.** Audio, transkrip, dan notula hanya diproses di server sendiri (BT-02, KNF-01). Termasuk: jangan pakai Web Speech API browser.
2. **Setiap butir notula wajib punya bukti** (segmen + kutipan) atau ditandai untuk dikonfirmasi notulis (KF-11, KNF-21).
3. **AI hanya menyusun draf; manusia memutuskan.** Notula tidak bisa diajukan tanda tangan selama ada butir bertanda yang belum dikonfirmasi.
4. **Data rapat asli Brida tidak boleh keluar dari perangkat tim** (tidak ke Colab, tidak ke Git, tidak ke cloud).

### B2. Tim dan kepemilikan

| Kode | Peran | Fokus | Nama (isi) |
|---|---|---|---|
| **A** | Web Engineer | Aplikasi Laravel: autentikasi, rapat, perekaman, editor, tanda tangan, PDF, API publik | ... |
| **B** | AI Engineer | Layanan AI Python: transkripsi, diarisasi, segmentasi topik, ekstraksi, validasi sumber, transkrip live | ... (disarankan pemilik PC RTX 3060) |
| **C** | Platform, Data, dan QA Engineer | Repo, Docker, CI, dataset dan evaluasi, templat PDF, halaman verifikasi, modul admin, dokumentasi, UAT | ... |

Kepemilikan path (dipaksakan lewat `.github/CODEOWNERS`):

| Path | Pemilik | Catatan |
|---|---|---|
| `apps/web/**` | A | kecuali baris di bawah |
| `apps/web/resources/views/pdf/**` | C | Templat PDF notula |
| `apps/web/resources/views/verify/**`, `apps/web/app/Http/Controllers/VerificationController.php` | C | Halaman verifikasi publik (UC-10) |
| `apps/web/app/Livewire/Admin/**`, `apps/web/resources/views/livewire/admin/**` | C | Modul admin (UC-12, UC-13) |
| `apps/web/app/Models/GlossaryTerm.php`, `apps/web/app/Models/AppSetting.php`, `apps/web/app/Support/Settings.php` | C | Glosarium dan pengaturan |
| `apps/web/database/migrations/*glossary*`, `*app_settings*` | C | Migrasi milik C |
| `apps/web/app/Console/Commands/PurgeRecordings.php` | C | Retensi audio (KNF-07) |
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
│   ├── README.md, CHANGELOG.md
│   ├── openapi/ai-service.yaml
│   ├── schemas/               # ai_job_request, ai_job_status, ai_result, live_messages, notula_pdf_data
│   └── fixtures/              # contoh valid tiap skema (+ sample_meeting_30s.wav, dibuat B)
├── eval/                      # dataset, anotasi, skrip evaluasi (C)
├── e2e/                       # tes end-to-end Playwright (C)
├── infra/                     # docker compose, env contoh, backup (C)
│   ├── docker-compose.yml
│   ├── docker-compose.gpu.yml
│   ├── docker/web.Dockerfile
│   ├── env/.env.example
│   └── scripts/
└── docs/                      # SRS, SDD, ADR, panduan pengguna (C koordinator)
    ├── srs/                   # SRS .docx (resmi), SRS .md (untuk Claude Code), kebutuhan.md (indeks)
    ├── sdd/
    ├── adr/
    ├── roles/                 # tiga panduan ini + README cara kerja + templat CLAUDE.local.md
    └── manual/
```

### B4. Stack dan versi (keputusan awal, dicatat di `docs/adr/`)

| Area | Pilihan | Alasan singkat |
|---|---|---|
| Web | PHP 8.3+, Laravel versi stabil terbaru, Livewire 3 + Alpine.js, Tailwind | Selaras dengan SIGAP (Laravel) dan mudah dipelihara tim teknis Brida (BT-01) |
| Basis data | MySQL 8 | Umum dipakai aplikasi Laravel pemda; dapat diganti PostgreSQL bila SIGAP memakai PostgreSQL (IS-03) |
| Antrean | Redis (Laravel Queue di sisi web, RQ di sisi AI) | Sederhana, satu Redis untuk keduanya dengan nama antrean berbeda |
| PDF | `spatie/laravel-pdf` (driver Browsershot/Chromium) | Teks PDF dapat dicari (KA-08) |
| QR | `chillerlan/php-qrcode` (keluaran SVG) | Ringan, tanpa layanan eksternal |
| Tanda tangan | `signature_pad` (JS) | Kanvas tanda tangan (KF-14) |
| Pemutar audio | `wavesurfer.js` | Bentuk gelombang + seek presisi untuk grounding |
| API publik | Laravel Sanctum + `spatie/laravel-webhook-server` | Token + webhook bertanda tangan (KF-17, KF-18) |
| Audit | `spatie/laravel-activitylog` | KNF-08 |
| AI service | Python 3.11, FastAPI, RQ, `uv` untuk dependensi | |
| STT | `faster-whisper` (kandidat: large-v3, large-v3-turbo) | Lokal, cepat di GPU 12 GB |
| Diarisasi | `pyannote.audio` (pipeline speaker-diarization versi terbaru di Hugging Face) | Unduh sekali dengan token HF, lalu jalan offline |
| LLM | Ollama (kandidat: Qwen3.5-9B, Gemma 4 12B, SEA-LION v4 8B, kuantisasi Q4) | Structured output dengan JSON schema, bisa unload (`keep_alive: 0`) |
| Embedding | `sentence-transformers` (BGE-M3 atau multilingual-e5) di CPU | Segmentasi topik dan deduplikasi |
| Evaluasi | `jiwer` (WER), `pyannote.metrics` (DER), `nltk` (Pk, WindowDiff) | |
| Deploy | Docker Compose + NVIDIA Container Toolkit | KNF-26 |

### B5. Konvensi Git dan PR

- **Alur:** GitHub Flow. `main` selalu bisa dijalankan. Branch dilindungi: wajib PR, minimal 1 review dari pemilik path, CI hijau.
- **Nama branch:** `web/<topik>`, `ai/<topik>`, `plat/<topik>`, `eval/<topik>`, `contract/<topik>`. Contoh: `web/recorder-chunk-upload`.
- **Commit:** Conventional Commits. `feat(web): ...`, `fix(ai): ...`, `chore(infra): ...`, `docs: ...`, `test(eval): ...`. Cantumkan ID kebutuhan jika relevan: `feat(web): editor autosave (KNF-17)`.
- **PR kecil:** target di bawah 400 baris perubahan. Satu PR satu tujuan.
- **Template PR** berisi: ringkasan, ID KF/KNF, cara uji, tangkapan layar (untuk UI), dampak ke kontrak (ya/tidak).
- **Issue dan board:** semua tugas jadi issue di GitHub Projects dengan label `peran:A|B|C`, `kf:KF-xx`, `milestone:M0..M5`. Kolom: Backlog, Pekan Ini, Dikerjakan, Review, Selesai.
- **Rahasia:** `.env`, token Hugging Face, kunci, audio, dan model **tidak pernah** masuk Git.
- **Review:** PR di-review dalam 24 jam. Jika pemilik path berhalangan, reviewer cadangan boleh menyetujui untuk file non-kontrak.

### B6. Kontrak antarkomponen (versi 1.0)

Kontrak ini yang membuat tiga orang bisa bekerja paralel. **Semua pihak membangun terhadap kontrak dan fixture, bukan terhadap implementasi orang lain.** Berkas resminya sudah ada di `contracts/` (skema, OpenAPI, fixture tervalidasi); bagian ini hanya ringkasan. Jika berbeda, `contracts/` yang berlaku.

#### B6.1 Layanan, port, dan volume bersama

| Layanan (compose) | Port lokal | Pemilik | Keterangan |
|---|---|---|---|
| `web` (nginx + php-fpm) | 8000 | A (kode), C (image) | Aplikasi Laravel |
| `web-queue` | - | A | `php artisan queue:work --queue=default,ai,pdf` |
| `web-scheduler` | - | A, C | `php artisan schedule:work` |
| `mysql` | 3306 | C | |
| `redis` | 6379 | C | Dipakai web dan AI |
| `ai-api` | 8100 | B | FastAPI: REST + WebSocket live |
| `ai-worker` | - | B | Worker RQ, satu proses, memegang GPU |
| `ollama` | 11434 | B, C | Hanya diakses `ai-worker` |

Volume bersama `sinora_data` dipasang di `/data` pada `web`, `web-queue`, `ai-api`, dan `ai-worker`:

```
/data/recordings/{meeting_id}/chunks/{session}_{seq}.webm   # ditulis web
/data/recordings/{meeting_id}/full.webm atau upload.{ext}  # ditulis web
/data/results/{job_id}/stage_*.json                         # ditulis AI (checkpoint)
/data/results/{job_id}/result.json                          # ditulis AI
/data/playback/{meeting_id}.mp3                             # ditulis web
/data/pdf/{meeting_id}/v{version}.pdf                       # ditulis web
```

Variabel lingkungan bersama (di `infra/env/.env.example`):

| Variabel | Dipakai | Contoh |
|---|---|---|
| `AI_SERVICE_URL` | web | `http://ai-api:8100` |
| `AI_PUBLIC_WS_URL` | web (dikirim ke browser) | `ws://localhost:8100/v1/live` |
| `AI_SHARED_SECRET` | web, AI | string acak 64 karakter |
| `AI_CALLBACK_URL` | web (dikirim ke AI) | `http://web/api/internal/ai/callback` |
| `SINORA_AI_MODE` | AI | `real` atau `mock` |
| `SINORA_DATA_DIR` | web, AI | `/data` |

#### B6.2 REST API layanan AI (pemilik B, klien A)

Semua permintaan dari web ke AI memakai header `Authorization: Bearer <AI_SHARED_SECRET>`. Spesifikasi lengkap ada di `contracts/openapi/ai-service.yaml`.

| Metode | Path | Fungsi |
|---|---|---|
| `GET` | `/v1/health` | `{ "status": "ok", "mode": "real|mock", "device": "cuda|cpu", "version": "0.1.0" }` |
| `POST` | `/v1/jobs` | Membuat pekerjaan pemrosesan. Respons `202 { "job_id": "...", "status": "queued" }` |
| `GET` | `/v1/jobs/{job_id}` | Status pekerjaan |
| `GET` | `/v1/jobs/{job_id}/result` | `AiResult` (hanya jika `status = succeeded`) |
| `POST` | `/v1/jobs/{job_id}/retry` | Lanjutkan dari tahap terakhir yang berhasil (KF-21). Respons `202` |

Isi `POST /v1/jobs`:

```json
{
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "audio_path": "/data/recordings/01J8Z6Q4X1ABCDEF1234567890/full.webm",
  "language": "id",
  "meeting": {
    "title": "Rapat Koordinasi Verifikasi Berkas Inovasi",
    "date": "2026-09-21",
    "agenda": "1. Verifikasi berkas inovasi\n2. Pembagian tim verifikator",
    "participants": ["Kepala Bidang", "Sekretaris", "Staf Verifikasi"]
  },
  "glossary": [{ "term": "Brida", "note": "Badan Riset dan Inovasi Daerah" }],
  "options": { "min_speakers": null, "max_speakers": null },
  "callback_url": "http://web/api/internal/ai/callback"
}
```

`agenda` dan `participants` boleh `null`. Jika `agenda` null, AI menyusun kerangka topik sendiri (KF-22).

Status pekerjaan (`GET /v1/jobs/{job_id}` dan isi callback):

```json
{
  "job_id": "job_7f3c2a",
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "status": "running",
  "stage": "diarize",
  "progress": 0.35,
  "error": null,
  "started_at": "2026-10-20T08:01:02Z",
  "finished_at": null
}
```

- `status`: `queued` | `running` | `succeeded` | `failed`
- `stage` (urutan tetap): `normalize` → `transcribe` → `diarize` → `clean` → `segment` → `extract` → `validate` → `done`
- `error`: `null` atau `{ "code": "...", "message": "...", "stage": "..." }`. Kode: `AUDIO_NOT_FOUND`, `AUDIO_DECODE_FAILED`, `AUDIO_TOO_LONG`, `STT_FAILED`, `DIARIZATION_FAILED`, `LLM_UNAVAILABLE`, `LLM_INVALID_OUTPUT`, `OUT_OF_MEMORY`, `INTERNAL`.

**Callback AI ke web:** `POST {callback_url}` setiap pergantian tahap dan saat selesai atau gagal. Isi = objek status di atas + `"event": "job.progress" | "job.succeeded" | "job.failed"`. Header `X-Sinora-Signature: sha256=<HMAC-SHA256(body, AI_SHARED_SECRET)>`. Web wajib memverifikasi tanda tangan. Callback bersifat best effort; web juga melakukan polling `GET /v1/jobs/{id}` setiap 15 detik sebagai cadangan. **Hasil tidak dikirim lewat callback**; web mengambilnya dari `/result`.

#### B6.3 WebSocket transkrip live (pemilik B, klien A)

- Token: web membuat JWT HS256 dengan `AI_SHARED_SECRET`, klaim `{ "sub": meeting_id, "scope": "live", "exp": now + 3 jam }`.
- Browser membuka `wss?://.../v1/live?token=<jwt>`.
- Browser → server: frame **biner** PCM 16-bit little-endian, 16 kHz, mono, 250 ms per frame (8000 byte). Pesan teks kontrol: `{"type":"stop"}`.
- Server → browser (JSON):
  - `{"type":"ready"}`
  - `{"type":"partial","text":"...","start_ms":723000,"end_ms":725400}`: teks sementara, boleh berubah
  - `{"type":"final","text":"...","start_ms":723000,"end_ms":726100}`: teks final untuk rentang itu
  - `{"type":"error","code":"...","message":"..."}`
- Transkrip live hanya pratinjau dan **tidak disimpan** sebagai transkrip resmi. Transkrip resmi dihasilkan ulang oleh pekerjaan batch.
- Skema pesan: `contracts/schemas/live_messages.schema.json`.

#### B6.4 Skema `AiResult` v1.0 (pemilik B, klien A dan C)

File: `contracts/schemas/ai_result.schema.json`. Contoh lengkap: `contracts/fixtures/ai_result.example.json`.

```json
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "$id": "https://sinora.local/schemas/ai_result.schema.json",
  "title": "AiResult",
  "type": "object",
  "required": ["schema_version", "job_id", "meeting_id", "audio", "models", "speakers", "segments", "topics", "items", "timings_ms", "warnings"],
  "properties": {
    "schema_version": { "const": "1.0" },
    "job_id": { "type": "string" },
    "meeting_id": { "type": "string" },
    "audio": {
      "type": "object",
      "required": ["duration_ms"],
      "properties": { "duration_ms": { "type": "integer", "minimum": 0 } }
    },
    "models": {
      "type": "object",
      "required": ["stt", "diarization", "llm"],
      "properties": {
        "stt": { "type": "string" },
        "diarization": { "type": "string" },
        "llm": { "type": "string" },
        "embedding": { "type": "string" }
      }
    },
    "speakers": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["label", "talk_time_ms", "sample"],
        "properties": {
          "label": { "type": "string", "pattern": "^SPK_[0-9]+$" },
          "talk_time_ms": { "type": "integer" },
          "sample": {
            "type": "object",
            "required": ["start_ms", "end_ms"],
            "properties": { "start_ms": { "type": "integer" }, "end_ms": { "type": "integer" } }
          },
          "suggested_name": { "type": ["string", "null"] }
        }
      }
    },
    "segments": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["id", "start_ms", "end_ms", "speaker", "text_raw", "text_clean"],
        "properties": {
          "id": { "type": "integer", "minimum": 1 },
          "start_ms": { "type": "integer" },
          "end_ms": { "type": "integer" },
          "speaker": { "type": ["string", "null"] },
          "text_raw": { "type": "string" },
          "text_clean": { "type": "string" }
        }
      }
    },
    "topics": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["id", "title", "start_ms", "end_ms", "source"],
        "properties": {
          "id": { "type": "string", "pattern": "^T[0-9]+$" },
          "title": { "type": "string" },
          "start_ms": { "type": "integer" },
          "end_ms": { "type": "integer" },
          "source": { "enum": ["agenda", "detected"] }
        }
      }
    },
    "items": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["id", "section", "topic_id", "text", "speakers", "evidence", "assignee", "due_date", "flagged", "flag_reason"],
        "properties": {
          "id": { "type": "string", "pattern": "^I[0-9]+$" },
          "section": { "enum": ["pembukaan", "pokok_pembahasan", "keputusan", "tindak_lanjut", "usulan", "penutup"] },
          "topic_id": { "type": ["string", "null"] },
          "text": { "type": "string" },
          "speakers": { "type": "array", "items": { "type": "string" } },
          "evidence": {
            "type": "array",
            "items": {
              "type": "object",
              "required": ["segment_id", "quote"],
              "properties": { "segment_id": { "type": "integer" }, "quote": { "type": "string" } }
            }
          },
          "assignee": { "type": ["string", "null"] },
          "due_date": { "type": ["string", "null"], "format": "date" },
          "flagged": { "type": "boolean" },
          "flag_reason": { "enum": [null, "evidence_not_found", "evidence_empty", "new_fact_in_text"] }
        }
      }
    },
    "timings_ms": { "type": "object", "additionalProperties": { "type": "integer" } },
    "warnings": { "type": "array", "items": { "type": "string" } }
  }
}
```

Aturan semantik yang wajib dipatuhi B dan dipercaya A:

- `segments[].id` unik dan berurutan mulai 1; `start_ms` naik.
- Setiap `items[].evidence[].segment_id` merujuk segmen yang ada.
- `flagged = true` jika tidak ada bukti valid. `flag_reason` menjelaskan sebabnya.
- `assignee` dan `due_date` hanya diisi jika diucapkan; selain itu `null`.
- `section = "usulan"` untuk usulan yang tidak disepakati; `keputusan` hanya untuk yang disepakati secara eksplisit.

Potongan contoh fixture (versi lengkap di `contracts/fixtures/ai_result.example.json`, dibuat B pada M0):

```json
{
  "schema_version": "1.0",
  "job_id": "job_demo_001",
  "meeting_id": "01J8Z6Q4X1ABCDEF1234567890",
  "audio": { "duration_ms": 3858000 },
  "models": { "stt": "faster-whisper/large-v3-turbo", "diarization": "pyannote/speaker-diarization", "llm": "ollama/qwen3.5:9b-q4_K_M", "embedding": "BAAI/bge-m3" },
  "speakers": [
    { "label": "SPK_1", "talk_time_ms": 912000, "sample": { "start_ms": 738000, "end_ms": 742000 }, "suggested_name": "Kepala Bidang" },
    { "label": "SPK_2", "talk_time_ms": 401000, "sample": { "start_ms": 751000, "end_ms": 755000 }, "suggested_name": null },
    { "label": "SPK_3", "talk_time_ms": 288000, "sample": { "start_ms": 725000, "end_ms": 728000 }, "suggested_name": null }
  ],
  "segments": [
    { "id": 140, "start_ms": 725000, "end_ms": 729000, "speaker": "SPK_2", "text_raw": "Bagaimana kalau tenggatnya diperpanjang seminggu, Pak?", "text_clean": "Bagaimana kalau tenggatnya diperpanjang seminggu, Pak?" },
    { "id": 141, "start_ms": 738000, "end_ms": 741000, "speaker": "SPK_1", "text_raw": "Tidak usah, kita tetap Jumat saja ji.", "text_clean": "Tidak usah, kita tetap Jumat saja." },
    { "id": 142, "start_ms": 751000, "end_ms": 753000, "speaker": "SPK_3", "text_raw": "Oke, sepakat Jumat.", "text_clean": "Oke, sepakat Jumat." }
  ],
  "topics": [
    { "id": "T1", "title": "Verifikasi berkas inovasi", "start_ms": 600000, "end_ms": 840000, "source": "agenda" }
  ],
  "items": [
    {
      "id": "I1", "section": "keputusan", "topic_id": "T1",
      "text": "Verifikasi berkas inovasi diselesaikan paling lambat Jumat, 2 Oktober 2026.",
      "speakers": ["SPK_1", "SPK_3"],
      "evidence": [{ "segment_id": 142, "quote": "Oke, sepakat Jumat" }],
      "assignee": null, "due_date": "2026-10-02", "flagged": false, "flag_reason": null
    },
    {
      "id": "I2", "section": "usulan", "topic_id": "T1",
      "text": "Perpanjangan tenggat verifikasi selama satu minggu.",
      "speakers": ["SPK_2"],
      "evidence": [{ "segment_id": 140, "quote": "diperpanjang seminggu" }],
      "assignee": null, "due_date": null, "flagged": false, "flag_reason": null
    }
  ],
  "timings_ms": { "normalize": 4200, "transcribe": 310000, "diarize": 140000, "clean": 21000, "segment": 18000, "extract": 260000, "validate": 900 },
  "warnings": []
}
```

#### B6.5 Kontrak data templat PDF (pemilik: A menyiapkan data, C membuat templat)

View: `resources/views/pdf/notula.blade.php`. Data dikirim sebagai satu variabel `$doc` bertipe `App\Pdf\NotulaPdfData` (kelas DTO dibuat A pada M0, fixture contoh dibuat C):

```php
final class NotulaPdfData {
    public function __construct(
        public array $instansi,     // ['nama' => string, 'alamat' => string, 'logo_path' => ?string, 'kop_baris' => string[]]
        public array $rapat,        // ['judul' => string, 'hari_tanggal' => string, 'waktu' => string, 'tempat' => string,
                                    //  'pimpinan' => string, 'notulis' => string, 'peserta' => ?string, 'agenda' => ?string]
        public array $bagian,       // [['key' => 'keputusan', 'label' => 'Keputusan',
                                    //   'topik' => [['judul' => ?string, 'butir' => [['teks' => string, 'penanggung_jawab' => ?string, 'tenggat' => ?string]]]]]]
        public array $tanda_tangan, // [['peran' => 'Notulis'|'Pimpinan Rapat', 'nama' => string, 'jabatan' => ?string,
                                    //   'nip' => ?string, 'gambar_data_uri' => string, 'waktu' => string]]
        public array $verifikasi,   // ['kode' => string, 'url' => string, 'qr_svg' => string]
        public array $meta,         // ['versi' => int, 'diterbitkan_pada' => string, 'halaman_total' => ?int]
    ) {}
}
```

Urutan bagian di PDF: pembukaan, pokok pembahasan, keputusan, tindak lanjut, usulan (opsional ditampilkan), penutup.

#### B6.6 Kunci pengaturan (pemilik C, dibaca A)

Dibaca lewat `App\Support\Settings::get(string $key, mixed $default = null)`. Sebelum C selesai (target M1), A memakai `config('sinora.*')` sebagai cadangan dengan kunci yang sama.

| Kunci | Tipe | Default |
|---|---|---|
| `instansi.nama` | string | `Badan Riset dan Inovasi Daerah Kota Makassar` |
| `instansi.alamat` | string | `""` |
| `instansi.logo_path` | string\|null | `null` |
| `instansi.kop_baris` | string[] | `["PEMERINTAH KOTA MAKASSAR", "BADAN RISET DAN INOVASI DAERAH"]` |
| `penandatangan.default` | string[] | `["notulis", "pimpinan"]` |
| `retensi.audio_hari` | int\|null | `null` (tidak dihapus) |
| `webhook.sigap.url` | string\|null | `null` |
| `webhook.sigap.secret` | string\|null | `null` |

#### B6.7 Status dan enum bersama

| Enum | Nilai |
|---|---|
| `meetings.status` | `scheduled`, `recording`, `processing`, `failed`, `draft_ready`, `awaiting_signature`, `final` |
| `minutes.status` | `draft`, `awaiting_signature`, `final` |
| `minute_items.section` | `pembukaan`, `pokok_pembahasan`, `keputusan`, `tindak_lanjut`, `usulan`, `penutup` |
| `users.role` | `notulis`, `pimpinan`, `admin` |
| `signatures.role` | `notulis`, `pimpinan` |
| `topics.source` | `agenda`, `detected`, `manual` |

Pemetaan nama tabel ke ERD SRS: `meetings` = rapat, `recordings` = rekaman, `speakers` = pembicara, `transcript_segments` = segmen_transkrip, `minutes` = notula, `minute_items` = butir_notula (tindak lanjut disimpan sebagai butir dengan `section = tindak_lanjut` beserta `assignee` dan `due_date`), `signatures` = tanda_tangan, `published_documents` = dokumen_final, `glossary_terms` = glosarium, `activity_log` = log_audit. Perbedaan ini dicatat di SDD.

#### B6.8 Proses perubahan kontrak

1. Buka PR ke `contracts/` dengan label `contract-change`, jelaskan alasan.
2. Perubahan **aditif** (field opsional baru) menaikkan versi minor (`1.0` → `1.1`) dan boleh langsung dipakai.
3. Perubahan **merusak** (hapus/ganti nama field, ubah makna) menaikkan versi mayor dan wajib disepakati di rapat mingguan.
4. Catat di `contracts/CHANGELOG.md`. CI `ci-contracts.yml` memvalidasi fixture terhadap skema.
5. Perbarui bagian B6 di ketiga panduan.

### B7. Jadwal, milestone, dan titik tunggu

Pekan mengikuti jadwal SRS (Pekan 1 dimulai 18 September 2026).

| Milestone | Pekan (tanggal) | Isi | Tanda selesai |
|---|---|---|---|
| **M0 Fondasi** | Pekan 2 (25 Sep s.d. 1 Okt) | Repo, CODEOWNERS, CI dasar, compose dasar, kontrak v1.0 + fixture, skeleton web dan AI, mock AI | `docker compose up` menjalankan web + mock AI; CI hijau |
| **M1 Jalur masing-masing** | Pekan 3 s.d. 5 (2 s.d. 22 Okt) | Web: auth, rapat, rekam, unggah, dispatch ke mock, editor dari fixture. AI: CLI STT + diarisasi + ekstraksi v0. Platform: dataset, benchmark STT/diarisasi, templat PDF v0, admin | Tiap jalur didemokan terpisah |
| **M2 Integrasi** | Pekan 6 s.d. 7 (23 Okt s.d. 5 Nov) | Web memakai AI asli; PDF end-to-end; tanda tangan | Rekaman nyata → notula PDF bertanda tangan |
| **M3 MVP** | Pekan 8 (6 s.d. 12 Nov) | Stabilisasi + demo MVP ke mitra | Demo lulus skenario MVP |
| **M4 Fitur lengkap** | Pekan 9 s.d. 11 (13 Nov s.d. 3 Des) | Grounding UI, pemetaan pembicara, topik, QR, live, retry, admin lengkap | Semua KF Tinggi selesai |
| **M5 Evaluasi dan UAT** | Pekan 12 s.d. 13 (4 s.d. 17 Des) | API publik + webhook, evaluasi KNF-19 s.d. 22, UAT mitra, uji kegunaan | Laporan evaluasi + UAT |
| **M6 Serah terima** | Pekan 14 (18 s.d. 24 Des) | Dokumentasi, manual, video, Expo | Paket serah terima |

**Titik tunggu (dependensi) dan cara menghindarinya:**

| # | Siapa menunggu | Menunggu apa | Kapan | Selama menunggu, kerjakan |
|---|---|---|---|---|
| T1 | A, B | C membuat repo, CODEOWNERS, proteksi branch | Hari 1 M0 (± 2 jam) | Pelajari kontrak, siapkan lingkungan lokal |
| T2 | A, B, C | Rapat kesepakatan kontrak v1.0 (1 sampai 2 jam) | Hari 2 M0 | Skeleton di folder sendiri |
| T3 | A | Mock AI dari B | Akhir M0 | Tidak perlu menunggu: A baru butuh di Pekan 4; sementara pakai fixture langsung |
| T4 | C | Layout dasar Livewire dan model `User` dari A | Hari 3 M1 | Infra, CI, dataset |
| T5 | C | Migrasi `published_documents` dari A (untuk halaman verifikasi) | Akhir Pekan 3 | Templat PDF dengan fixture DTO |
| T6 | A | Templat PDF v0 dari C | Pekan 6 | Pakai templat sementara polos |
| T7 | A | Pipeline AI asli dari B | Pekan 6 | Mock mode dengan fixture |
| T8 | C | Modul ekstraksi v0 dari B (untuk benchmark LLM) | Akhir Pekan 5 | Benchmark STT dan diarisasi, anotasi data |
| T9 | B | Laporan benchmark model dari C (ADR-002) | Akhir Pekan 6 | Pakai kandidat default di `configs/default.yaml` |
| T10 | Semua | UAT butuh semua fitur | Pekan 12 | Tidak dapat dihindari; siapkan skenario UAT lebih awal |
| T11 | C | Dokumentasi API (Scribe) dari A | Pekan 13 | Manual pengguna |
| T12 | C | Akses GPU untuk benchmark | Pekan 3 s.d. 6 | Data publik: Kaggle/Colab GPU. Data Brida: PC RTX 3060 sesuai jadwal pakai dengan B |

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
