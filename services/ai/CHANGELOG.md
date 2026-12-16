# Changelog layanan AI (`services/ai`)

Mencatat versi prompt, konfigurasi bawaan, dan model per rilis layanan AI. Perubahan kontrak dicatat terpisah di [`contracts/CHANGELOG.md`](../../contracts/CHANGELOG.md).

## Belum dirilis

- LLM eksternal opsional untuk instalasi **di luar Brida** (ADR-006): `llm.provider: gemini` dengan klien REST `GeminiClient` (keluaran `responseJsonSchema`, kunci di header, salah skema diulang sekali, 429/5xx diulang) dan kandidat `configs/candidates/llm_gemini.yaml`. Gerbang `llm/policy.py` menolak penyedia eksternal tanpa `SINORA_AI_IZINKAN_LLM_EKSTERNAL=ya` dan `GEMINI_API_KEY` di worker start (kode keluar 4), `doctor` (pemeriksaan `llm_lokal`), dan pembuatan klien. Tag Ollama sebagai pemeriksa penyedia lain ditolak. Bawaan tetap `ollama`; tes menjaga bawaan dan semua kandidat lain tetap lokal. Audio, ASR, diarisasi, dan embedding selalu lokal. Mutu Gemini belum diukur.

## 0.3.0 · rilis beku untuk Expo dan serah terima (16 Desember 2026)

Kontrak: 2.2.0 (`AiResult` `schema_version` 2.0). ADR-002 berstatus **Diterima**. Model, versi paket, dan prompt sama dengan 0.2.0 kecuali yang disebut di bawah; versi paket `sinora-ai` kini mengikuti changelog (sebelumnya tertinggal di 0.1.0).

### Konfigurasi bawaan yang berubah sejak 0.2.1

| Kunci | Nilai | Alasan |
|---|---|---|
| `asr.hotwords_from_glossary` | `true` (sebelumnya `false`) | Benchmark B 4 Des: istilah tepat 34 → 43 dari 55, WER 0,329 → 0,326. Evaluasi 16 Des (rapat mitra 2, `eval/results/20261216_awal.md`): WER 0,306 → 0,300, butir bertanda 15,6% → 8%, pelanggaran bukti tetap 0; rapat 59,7 menit selesai 17,8 menit (KNF-13). Kembali ke perilaku lama: `configs/candidates/asr_tanpa_hotwords.yaml` |

LLM utama tetap `qwen3.5:9b`. Penantang `gemma4:12b` (T8, 16 Des, checkpoint rapat mitra 2 yang sama): narasi lebih panjang (20 vs 9 paragraf, cakupan segmen 0,367 vs 0,265) tetapi tahap extract + compose 1,7 kali lebih lama (226 vs 132 detik) dan pada pembacaan manual ada paragraf yang saling bertentangan serta pengulangan. Dengan KNF-13 yang sudah dekat batas, penantang tidak dipakai.

### Kinerja terukur (RTX 3060 12 GB, WSL2, `sinora-ai run`, 16 Des)

| Rekaman | Durasi | Waktu proses | Puncak VRAM | Catatan |
|---|---|---|---|---|
| Rapat uji mitra | 12,6 menit | 3,9 menit | 9,5 GB | model sudah termuat; WER 0,300 terhadap transkrip mesin pembanding |
| Rapat kerja DPR RI (publik) | 59,7 menit | 17,8 menit | 9,7 GB | KNF-13 ≤ 20 menit; tanpa OOM; 0 pelanggaran bukti |

### Perubahan lain sejak 0.2.1

- `segment` dengan agenda: butir per jendela kini dipilih untuk seluruh rapat sekaligus (`agenda_path`, Viterbi), bukan butir paling mirip per jendela. Konfigurasi bawaan baru: `segment.agenda_switch_penalty: 0.15` (biaya pindah butir) dan `segment.agenda_backward_penalty: 0.10` (tambahan bila kembali ke butir lebih awal); keduanya 0 = perilaku lama. Penyebab: pada sesi tanya jawab, salam setiap penanya ("Assalamualaikum, terima kasih pimpinan") membuat jendela unggul tipis (±0,03) ke butir "Pembukaan rapat", sehingga potongan di tengah dan akhir rapat tercocokkan ke pembukaan. Uji ulang BGE-M3 + qwen3.5:9b pada transkrip DPR 60 menit dengan agenda dua butir buatan: pembukaan kini hanya menit 0 sampai 7, menit 7 sampai 59 seluruhnya butir kedua (sebelumnya menit 42 sampai 52 menjadi "Pembukaan rapat"). Rapat tanpa agenda tidak terpengaruh.
- `segment` **dengan agenda**: butir agenda yang dibahas lebih dari `max_topic_min` sebelumnya dipecah menjadi beberapa topik berjudul **persis sama** (tanpa penanda apa pun). Kini tiap potongan diberi judul "<butir agenda>: <fokus>" (fokus ≤ 5 kata dari LLM, prompt `topic_subtitles_v2` yang menggantikan v1 dengan batas kata dan gaya sebagai isian), sehingga butir agenda tetap terbaca. Tanpa LLM, bila gagal, atau bila fokusnya kembar atau hanya mengulang butir, potongan setelah yang pertama diberi "(lanjutan)". Diuji dengan qwen3.5:9b pada transkrip DPR 60 menit dengan agenda dua butir buatan: empat potongan butir kedua mendapat judul berbeda (misalnya "Penjelasan kinerja keuangan Kementerian BUMN: Kerjasama Bio Farma dan Sinovac"), tanpa peringatan. Temuan terpisah yang belum diubah: potongan penutupan rapat di menit 42 tercocokkan ke butir "Pembukaan rapat".
- Judul topik yang dipotong batas 8 kata (juga judul "(lanjutan)", 7 kata) tidak lagi berakhir dengan kurung terbuka atau kata sambung menggantung. Agenda "Pembahasan DIM RUU tentang Satu Data Indonesia (Sesi Penuh 1 Jam 45 Menit)" sebelumnya menjadi "... Indonesia (Sesi"; kini "Pembahasan DIM RUU tentang Satu Data Indonesia". Kata sambung atau tanda baca di ujung judul ("dan", "untuk", koma) selalu dibuang. Akibatnya topik pertama rapat itu kini ikut dikenali sebagai bagian pembahasan panjang dan diberi judul fokus (diuji ulang dengan qwen3.5:9b).
- `segment` tanpa agenda: potongan **bersebelahan** dari satu pembahasan panjang (dipecah karena melewati `max_topic_min`) kini diberi judul fokus masing-masing oleh LLM (prompt baru `topic_subtitles_v1`, satu panggilan per pembahasan, teks berupa cuplikan awal, tengah, dan akhir potongan). Sebelumnya semua potongan berjudul sama dengan akhiran "(lanjutan)": rekaman DPR 60 menit menghasilkan lima "Penjelasan Kinerja Keuangan Kementerian BUMN (lanjutan)", dua rekaman 105 menit sepuluh dan tujuh. Diuji ulang dengan qwen3.5:9b pada ketiganya: semua potongan mendapat judul berbeda yang sesuai isi (misalnya "Kerjasama Bio Farma dan Sinovac untuk vaksin"), tanpa peringatan, tambahan waktu tahap ±10 detik per pembahasan. Bila LLM tidak ada, gagal (dicatat sebagai peringatan), memberi judul kosong atau kembar, atau judulnya sama dengan topik lain, judul "(lanjutan)" tetap dipakai. Topik yang dibahas ulang di tempat lain tetap diberi "(lanjutan)".
- Glosarium: varian salah dengar kini **hanya cocok persis**; kemiripan dihitung terhadap istilah baku saja. Sebelumnya kata yang sekadar mirip sebuah varian ikut diganti, sehingga "dokter Hadi sudah datang" (nama orang) menjadi "daftar hadir sudah datang" karena mirip varian "dokter hadir". Diuji ulang pada transkrip rapat mitra 2 dan dua rapat DPR (±15,6 ribu kata): 17 koreksi yang ada tidak berubah.
- Glosarium dasar: varian `notulah` dan `matulah` untuk `notula` (salah dengar di rapat mitra 2: "notulahnya", "matulah rapat"). Ditolak setelah diuji: `terhadir` (merusak "menurut laporan terhadir sekitar 41 anggota") dan `dr hadir` (bisa menimpa nama orang).
- Prompt `extract_v3` sebagai **kandidat uji** (`configs/candidates/extract_logat.yaml`), bawaan tetap `extract_v2`: aturan makna logat Makassar ("kita"/"ki" kepada lawan bicara = Anda, `ji` = hanya, `mi` = sudah, `pi` = nanti/setelah, "sebentar sore" = nanti sore, "nabilang X" = menurut X, "bede" = katanya) dan larangan menjadikan partikel atau kata berpartikel ("adami") sebagai nama. Uji lab qwen3.5:9b tiga ulangan: kalimat berlogat baru 17/33 → 23/33, dua kalimat kontrol "kita" = bersama tetap benar, rapat mitra 2 setara (18 vs 17 butir, 70 detik). Belum bawaan karena pada satu kalimat uji tenggat hilang dari butir, dan kalimat ujinya buatan (rekaman berlogat yang tersedia baru 12,6 menit).
- Uji yang **tidak** dipakai: partikel logat sebagai `hotwords` ASR. Pada rapat mitra 2 "itu ji" memang kembali (sebelumnya "Itu, Jim"), tetapi tanda baca dan kapital hilang di sebagian besar transkrip dan hotwords bocor ke bagian hening ("kodong" muncul 8 kali tanpa diucapkan).
- `progress` job berbobot waktu (`pipeline/progress.py`): sebelumnya indeks tahap / 8, sehingga bilah progres melompat ke 0,75 lalu tertahan lama di `compose` (±38% waktu proses). Bobot tahap kini sebanding laju proses (detik per menit audio; nilai awal dari rapat 15 dan 105 menit di RTX 3060, total ±19,5 dtk/menit) dan diperbarui dari `timings_ms` setiap job nyata yang berhasil (rata-rata bergerak, `progress_rates.json` di `SINORA_AI_DATA_DIR`). `transcribe` (per potongan), `extract` (per jendela), dan `compose` (per topik dan per pemeriksaan) melaporkan kemajuan di dalam tahap, paling sering sekali per 10 detik dan naik minimal 0,01; laporan dari thread ASR diteruskan aman ke event loop. Kontrak tidak berubah (`progress` tetap 0..1 dan monoton); web bisa memperkirakan sisa waktu dari `lama_berjalan × (1 − progress) / progress`.
- `validate`: label pembicara yang tidak ada di transkrip (mis. `SPK_n` yang disalin LLM dari contoh prompt, `SPK_?`, atau `SPK_9` padahal pembicara hanya tiga) tidak lagi lolos ke notula. Awalan gaya dialog `SPK_x:` asing di awal paragraf atau butir dibuang; label asing di tempat lain membuat bloknya `flagged: true` (`new_fact_in_text`) dan menambah satu peringatan. Ditemukan di PDF uji (paragraf diawali "SPK_n:"). Prompt dan konfigurasi bawaan tidak berubah; kasus regresi `08_label_pembicara_asing`.
- Tes `test_token_ditolak` membuat token saat tes berjalan: token `ttl-tanpa-iat` yang dibuat saat koleksi bisa tinggal < 900 detik pada suite panjang dan lolos.
- Ketidakcocokan kode dan konfigurasi saat deploy (umpan balik integrasi, job gagal 30 Sep karena `chunks.short_standalone` dari #58): `load_pipeline_config` mengubah galat validasi menjadi `ConfigError` berbahasa Indonesia yang menyebut kunci tidak dikenal atau isian tidak valid beserta perintah pemulihan; worker menolak start (kode keluar 4) bila konfigurasi tidak cocok; skrip `deploy/update.sh` memperbarui dengan urutan aman (tolak bila ada job, pull `--ff-only`, sync, `doctor` sebelum restart, restart, cek health); runbook `deploy/README.md` bagian 2b.
- `doctor`: pemeriksaan `paket_qwen_asr` kini mencoba mengimpor `qwen_asr`, bukan hanya mengecek paket terpasang. `qwen-asr` 0.0.6 terpasang tetapi gagal diimpor di transformers 5.x, dan sebelumnya dilaporkan OK. Pesan galat memuat penyebab dan menunjuk ke venv terpisah.
- `AI_CORS_ORIGINS`: origin web tambahan untuk CORS dan `Origin` WebSocket lewat variabel lingkungan (dipisah koma; `*` dan entri tidak valid ditolak saat start). Daftar origin yang sebelumnya tertulis di kode (host Funnel dan IP tailnet PC GPU) dihapus; instalasi yang membutuhkannya mengisi `AI_CORS_ORIGINS` di `ai.env`. Bawaan kini hanya `APP_URL`.
- `scripts/bench/asr_bench.py`: benchmark ASR lokal untuk PC GPU (`run` dan `report`). Membandingkan `fw`, `fw_hot`, `fw_merge`, `qwen`, dan varian lain pada berkas yang diberikan, dengan diarisasi bersama per berkas. Mencatat WER/CER terhadap pembanding, sub/hapus/sisip, istilah tepat, waktu tahap ASR, RTF, puncak VRAM (NVML), dan teks yang dibuang filter, lalu menerapkan aturan ganti ADR-002. Keluaran wajib di luar repo.
- `segment` tanpa agenda: topik bersebelahan yang mirip (≥ `segment.merge_threshold`) atau berjudul sama digabung selama tetap ≤ `max_topic_min` (R5.5); sebelumnya diberi "(lanjutan)" atau judul kembar. "(lanjutan)" tidak lagi terpotong batas 8 kata, judul kembar yang berjauhan ikut diberi "(lanjutan)", dan butir pseudo-agenda kembar dihitung sekali. Prompt dan konfigurasi bawaan tidak berubah.
- Opsi uji M4 tanpa mengubah bawaan: `asr.hotwords_from_glossary` (istilah glosarium sebagai `hotwords` faster-whisper per job, dibatasi 400 karakter; kandidat `asr_hotwords_glosarium.yaml`) dan `chunks.short_standalone: transcribe` untuk `short_segments: merge` (potongan pendek tanpa tetangga pembicara sama ditranskripsi sendiri lalu disaring filter halusinasi; kandidat `chunks_merge.yaml`). `AsrEngine.transcribe` menerima `hotwords` per panggilan.
- Mesin penantang `qwen3_asr` (ADR-002, R5.3, R5.10): `Qwen3AsrEngine` untuk batch (`configs/candidates/asr_qwen3.yaml`, `Qwen/Qwen3-ASR-1.7B` bf16) dan `Qwen3AsrStreaming` untuk live (`configs/candidates/live_qwen3.yaml`, `Qwen/Qwen3-ASR-0.6B`). Bahasa dipaksa Indonesia, tanpa konteks antar-potongan, satu potongan teks per potongan audio (tanpa cap waktu kata). Paket `qwen-asr` 0.0.6 mem-pin `transformers==4.57.6`, sedangkan extra `gpu` memakai 5.x, jadi paket itu tidak dimasukkan ke `pyproject.toml`; pemasangan dan kecocokannya diuji di PC GPU (`docs/model.md`). `doctor` memeriksa paket dan cache model Qwen bila dipilih. Default tetap faster-whisper.
- Dokumentasi teknis `docs/` (B-M6-01): arsitektur dan alur tahap, konfigurasi, mengganti model (termasuk pemasangan Qwen3-ASR), setup Windows + WSL2 + GPU, Tailscale Funnel, demo dan demo tanpa internet, pemecahan masalah.
- Kontrak 2.2.0: `segments[].low_confidence` (opsional) berisi rentang karakter kata kurang yakin di `text_raw` beserta probabilitas kata ASR. Diisi bila `asr.low_confidence_threshold` diatur (bawaan `null` = mati; nilai uji yang disarankan 0,5). Kunci ini menyalakan `word_timestamps` faster-whisper; waktu proses dan ketepatan penandaan belum diukur di PC GPU. Mesin tanpa probabilitas kata tidak mengirim field ini.
- Mode mock menyajikan contoh `low_confidence` dari fixture kontrak (segmen 5, 13, 22).

## 0.2.1 · akses publik lewat Tailscale Funnel (29 September 2026)

- `deploy/`: service systemd pengguna (Redis, API, worker), skrip Funnel (`on`/`off`/`status`/`url`, port publik 8443), `install.sh` yang membuat rahasia di luar repo, dan panduan.
- Mode real tanpa `/docs`, `/redoc`, `/openapi.json` (kontrak ada di `contracts/openapi`), sehingga satu-satunya endpoint tanpa kredensial adalah `/v1/health`.
- Playback tanpa `token` menjawab `401 token_invalid` sesuai OpenAPI (sebelumnya `422`).
- Model, prompt, dan konfigurasi sama dengan 0.2.0.

## 0.2.0 · kandidat beku untuk demo dan gladi (28 September 2026)

Kontrak: 2.1.0 (`AiResult` `schema_version` 2.0).

### Model

| Tahap | Model | Versi atau tag | Sumber |
|---|---|---|---|
| Diarisasi | `pyannote/speaker-diarization-community-1` | pyannote.audio 4.0.7 | cache HF lokal (`HF_HUB_OFFLINE=1`) |
| ASR batch | faster-whisper `large-v3-turbo` (`mobiuslabsgmbh/faster-whisper-large-v3-turbo`), `int8_float16` | faster-whisper 1.2.1, ctranslate2 4.8.2 | cache HF lokal (`SINORA_MODEL_DIR`) |
| ASR live | faster-whisper `small` (`Systran/faster-whisper-small`), `int8` | sama | cache HF lokal |
| VAD | Silero VAD | silero-vad 6.2.3 (model di dalam paket) | pip |
| Embedding | `BAAI/bge-m3`, CPU | sentence-transformers 6.1.0 | cache HF lokal |
| LLM utama | `qwen3.5:9b` Q4_K_M, digest `6488c96fa5fa`, `think=false`, `num_ctx` 16384, suhu 0 | Ollama | `ollama pull qwen3.5:9b` |
| LLM pemeriksa konsistensi | `gemma4:12b` Q4_K_M, digest `4eb23ef187e2`, `think=false` | Ollama | `ollama pull gemma4:12b` |
| Runtime | torch 2.14.0 (CUDA 13), Python 3.12 | | |

### Prompt (`sinora_ai/pipeline/prompts/`)

| Tahap | Prompt | Catatan |
|---|---|---|
| clean | `clean_v1` | perapian LLM **mati** bawaan (`clean.llm: false`) |
| segment | `topics_v1`, `topic_titles_v1`, `topic_subtitles_v2` | pseudo-agenda, judul topik, dan judul potongan pembahasan panjang (dengan agenda: "<butir>: <fokus>") |
| extract | `extract_v2` | arahan tanpa "sepakat" menjadi tindak lanjut, peragaan bukan tugas, arah saran dipertahankan (`extract_v1` disimpan untuk perbandingan) |
| compose | `narrative_v2`, `items_v1`, `rewrite_v1`, `consistency_v1` | narasi tanpa kalimat lisan tersalin; pemeriksa konsistensi per topik |

### Konfigurasi bawaan yang berubah sejak 0.1.0 (`configs/default.yaml`)

| Kunci | Nilai | Alasan (uji rekaman 12,6 menit) |
|---|---|---|
| `chunks.merge_gap_s` | 3,0 | WER 0,41 → 0,305 |
| `clean.llm` | `false` | perapian LLM memperburuk WER dan tahap paling lambat |
| `glossary` | 15 istilah dasar beserta varian salah dengar | istilah kunci notulensi, SIGAP, tanda tangan, dan daftar hadir tertulis benar |
| `extract.prompt`, `compose.prompt` | `extract_v2`, `narrative_v2` | 12/13 poin acuan |
| `extract.near_dup_word_overlap` | 0,5 | butir kembar disatukan |
| `compose.consistency`, `compose.consistency_model` | `true`, `gemma4:12b` | salah isi dari tafsir LLM 1 → 0 |
| `compose.map_terms` | `true` | istilah Inggris di narasi 7 → 0 |
| `segment.agenda_switch_penalty`, `segment.agenda_backward_penalty` | 0,15, 0,10 | salam penanya tidak lagi memindahkan potongan ke butir "Pembukaan" (uji DPR 60 menit, agenda buatan) |

### Kinerja terukur (RTX 3060 12 GB, WSL2)

| Rekaman | Durasi | Waktu proses | Puncak VRAM | Catatan |
|---|---|---|---|---|
| Rapat uji mitra | 12,6 menit | 246 detik | 9,9 GB | 12/13 poin acuan, WER 0,303 |
| Rapat kerja DPR RI (publik) | 59,7 menit | 19,1 menit (unggah bertahap, antrean, pipeline) | 9,8 GB | KNF-13 ≤ 20 menit terpenuhi; tanpa OOM |

### Operasional

- LLM dimuat sekali untuk tahap LLM lalu dilepas setelah `compose`, sebelum tahap GPU lain, dan saat job gagal. Model pemeriksa dimuat sekali setelah semua topik tersusun.
- `sinora-ai doctor` memeriksa cache model (whisper batch dan live, pyannote, embedding) serta tag model Ollama utama dan pemeriksa.
- Target Docker `gpu` menyalakan semua mesin nyata secara bawaan (`SINORA_AI_REAL_ENGINES=all`, `HF_HUB_OFFLINE=1`).

## 0.1.0 · kerangka layanan (26 September 2026)

- Mode mock kontrak 2.0/2.1, unggahan asli, backend pipeline dengan antrean Redis dan checkpoint, mesin nyata tersuntik, CLI `doctor`, `run`, dan `stage`.
