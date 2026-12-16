# ADR-002: Pemilihan model dan pola pipeline AI

- **Status:** Diterima (16 Desember 2026, rilis layanan AI 0.3.0). Kalibrasi ulang pada split dev C menyusul tanpa mengubah status, kecuali aturan ganti terpenuhi
- **Tanggal:** 26 September 2026
- **Pengambil keputusan:** B (usulan), C (benchmark dan finalisasi), A (dampak ke web)
- **Kebutuhan terkait:** KF-05, KF-07, KF-08, KF-10, KF-11, KF-13, KNF-01, KNF-12, KNF-13, KNF-19 s.d. KNF-22, KNF-27

## Konteks

SINORA harus mengubah rekaman rapat berbahasa Indonesia (60 menit, logat Makassar, satu mikrofon di ruang rapat) menjadi narasi Jalannya Rapat yang bernomor, kronologis, dan setiap paragrafnya punya bukti segmen (rapat mitra 2, kontrak 2.0). Semua model berjalan lokal pada satu GPU RTX 3060 12 GB (KNF-01, BT-03). Target waktu proses rekaman 60 menit paling lama 20 menit (KNF-13). ADR-001 menunda pemilihan model ke ADR ini.

Uji asap B pada 25 sampai 26 September 2026 memakai satu rekaman 12,6 menit (rekaman rapat mitra 2) di lingkungan lab di luar repo. Angka di bagian "Data awal" belum mewakili benchmark T8/T9 dari C.

## Pilihan yang dipertimbangkan

1. **Transcribe-then-diarize** (WhisperX atau faster-whisper lalu pyannote, penyelarasan per kata).
2. **Diarize-then-transcribe**: pyannote dulu, lalu setiap giliran bicara ditranskripsi terpisah.
3. **Model end-to-end** ASR + diarisasi dalam satu model.

## Keputusan

| Komponen | Default | Penantang | Catatan |
|---|---|---|---|
| Pola pipeline | Diarize-then-transcribe | - | Giliran bicara berurutan dari pembicara yang sama digabung, padding 0,3 detik, potongan < 0,5 detik dibuang secara default (`short_segments: drop`; `merge` hanya opsi) |
| ASR batch | faster-whisper + Whisper large-v3-turbo, `int8_float16`, batched, `language="id"` | Qwen3-ASR-1.7B | Antarmuka `AsrEngine`: `faster_whisper_engine`, `qwen3_asr_engine` |
| Aturan ganti ASR | - | Penantang menggantikan default jika WER **≥ 10% relatif lebih rendah** dan waktu proses **≤ 1,5 kali** default pada benchmark C | Diukur pada split dev C, bukan satu rekaman |
| Konteks antar-potongan | **Tidak dipakai** (`condition_on_previous_text=false`, tanpa `initial_prompt` teks sebelumnya) | - | Konteks membuat Whisper berhenti dini dan Qwen menyalin konteks |
| Glosarium | Tidak dipakai sebagai `initial_prompt`; dikirim sebagai `hotwords` faster-whisper (`asr.hotwords_from_glossary: true`, sejak 0.3.0) | - | Koreksi istilah di tahap `clean`: pencocokan fuzzy terhadap glosarium lalu dirapikan LLM, tanpa menambah fakta |
| Gerbang hening/derau | Silero VAD + ambang energi sebelum ASR | - | Kedua mesin berhalusinasi pada hening atau derau |
| Diarisasi | pyannote `speaker-diarization-community-1` | - | Token HF hanya untuk unduhan pertama, lalu `HF_HUB_OFFLINE=1` |
| WhisperX | Tidak dipakai langsung | - | Tidak cocok dengan pola diarize-then-transcribe; komponen penyelarasnya boleh dirujuk bila perlu |
| LLM | Qwen3.5-9B Q4 via Ollama, `think=false`, `num_ctx` 16k, structured output JSON schema, `temperature` 0 | Gemma 4 12B, SEA-LION v4 8B | Muat bergantian dengan ASR; `keep_alive: 0` setelah tahap LLM |
| Narasi rapat panjang | Disusun bertahap: per topik, lalu digabung dan dinomori ulang | - | Uji asap: narasi sekali jalan pada 12,6 menit sudah turun cakupannya |
| ASR live | faster-whisper `small` + Silero VAD | Qwen3-ASR-0.6B | Hanya pratinjau (KF-05); tidak berbagi GPU dengan batch saat batch berjalan |

Catatan lingkungan (dari uji asap): ctranslate2 4.8 membutuhkan `nvidia-cublas-cu12` berdampingan dengan torch cu130 (atur `LD_LIBRARY_PATH` ke library dalam venv); torch 2.14 mengompilasi kernel Triton sehingga membutuhkan header Python (pakai Python kelolaan uv atau paket `python3.12-dev`).

## Konsekuensi

- Pola diarize-then-transcribe memberi batas pembicara yang bersih untuk narasi ("SPK_n menyampaikan ..."), tetapi kata di batas giliran bisa terpotong; padding 0,3 detik dan opsi `merge` menjadi kendali.
- Mematikan konteks antar-potongan menurunkan WER pada uji asap, tetapi istilah khusus lebih sering salah eja. Koreksi dipindah ke tahap `clean` dan harus diukur (C).
- Qwen3-ASR sekitar 4 kali lebih lambat dengan mutu setara pada uji asap; tetap diuji sebagai penantang karena CER-nya lebih rendah.
- Semua tahap muat bergantian di 12 GB (puncak 6,6 GB pada uji asap), menyisakan ruang untuk `num_ctx` 16k.
- Keputusan final (tabel, rekomendasi, alasan) ditulis C setelah benchmark T9 pada data berlabel. Bagian "Data awal" di bawah tidak diubah; hasil benchmark ditambahkan sebagai bagian baru.

## Data awal

Isi `~/sinora-lab/out/ringkasan_adr002.md` (uji asap B, di luar repo), dimuat apa adanya:

# Ringkasan uji asap untuk ADR-002 (B, 2026-09-26)
- Lingkup: 1 rekaman (mitra #2, 12,6 mnt), RTX 3060 12 GB/WSL2. Pembanding juga transkrip mesin: WER hanya relatif. Belum mewakili benchmark T8/T9 dari C.
- Diarisasi pyannote community-1: RTF 0,031, VRAM 2,0 GB, 3 pembicara (jumlah belum diverifikasi manual).
- ASR default (tanpa konteks, potongan < 0,5 s dibuang): faster-whisper large-v3-turbo int8_float16 WER 0,308, RTF 0,025, 1,6 GB; Qwen3-ASR-1.7B bf16 WER 0,316 (CER 0,164 vs 0,181), RTF 0,108, 4,9 GB.
- Konteks teks potongan sebelumnya merusak keduanya: Whisper WER 0,378 (berhenti dini di potongan panjang), Qwen 0,488 (menyalin konteks pada potongan pelan, 229 sisipan). Putusan: jangan dipakai.
- initial_prompt glosarium statis: istilah tepat naik 15 -> 28 (setara pembanding) tetapi WER 0,346 karena kata hilang naik 105 -> 153. Perlu cara lain (koreksi pasca-ASR atau hotwords), bukan prompt.
- Potongan < 0,5 s digabung (33 ditempel, 18 berdiri sendiri): +48 kata, kata hilang 105 -> 76, tetapi sisipan 30 -> 49; WER 0,317 (setara). Belum sepadan; perlu filter halusinasi untuk potongan berdiri sendiri.
- Halusinasi pada hening/derau: Whisper "Terima kasih.", Qwen kalimat utuh. Wajib ada ambang energi/VAD sebelum ASR.
- LLM qwen3.5:9b (Ollama, JSON schema, think=false): 6,5 GB, ~54 tok/s, 22 s untuk 2 uji; schema selalu dipatuhi. 0 keputusan (perlu cek manual). Narasi 10 paragraf lolos cek format, cakupan segmen 57%, 6 kandidat fakta baru perlu ditinjau.
- Ekstrapolasi 60 mnt, berurutan: jalur Whisper ~4,5 mnt (diarisasi 1,6 + ASR 1,3 + LLM 1,4); jalur Qwen ~9 mnt. Prompt LLM ~9 rb token -> num_ctx 16k. Semua tahap muat bergantian di 12 GB (puncak 6,6 GB).
- Rekomendasi sementara: Whisper turbo sebagai default (4x lebih cepat, mutu setara), Qwen3-ASR sebagai kandidat banding di benchmark C; tanpa konteks antar-potongan; qwen3.5:9b layak jadi kandidat LLM.
- Lingkungan: ctranslate2 4.8 butuh nvidia-cublas-cu12 di samping torch cu130; torch 2.14 butuh header Python (pakai Python kelolaan uv atau python3.12-dev).
- Berikutnya: >= 3 rekaman dengan transkrip manual (anotasi C), verifikasi diarisasi, uji narasi 60 mnt sekali jalan vs bertahap.

# Benchmark lanjutan B (2026-12-04, PC GPU, di luar repo)

Hasil `services/ai/scripts/bench/asr_bench.py` (keluaran `~/sinora-lab/out/bench_20261006/`, dilanjutkan 4 Des). Data: sampel kontrak 33 detik, rapat mitra #2 (12,6 menit; pembanding transkrip mesin, jadi WER hanya relatif), dan rapat terbuka DPR 59,7 menit (tanpa pembanding, hanya waktu). Status ADR tetap **Diusulkan** sampai benchmark C pada split dev.

| Varian | WER | CER | Sub/Hapus/Sisip | Istilah tepat | Waktu ASR total | RTF | Puncak VRAM |
|---|---|---|---|---|---|---|---|
| `fw` large-v3-turbo int8_float16 (default) | 0,329 | 0,214 | 135/164/26 | 34/55 | 110 s | 0,025 | 1,2 GB |
| `fw_hot` + hotwords glosarium | 0,326 | 0,213 | 115/180/27 | 43/55 | 109 s | 0,025 | 1,1 GB |
| `fw_merge` + `short_segments: merge` | 0,352 | 0,238 | 149/171/28 | 31/55 | 119 s | 0,027 | 1,1 GB |
| `fw_hot_merge` | 0,335 | 0,218 | 121/182/28 | 43/55 | 117 s | 0,027 | 1,1 GB |
| `qwen` Qwen3-ASR-1.7B bf16 | 0,332 | 0,182 | 199/94/35 | 31/55 | 535 s | 0,122 | 3,4 GB |
| `qwen_merge` | 0,325 | 0,188 | 201/83/37 | 31/55 | 528 s | 0,121 | 3,5 GB |

- **Aturan ganti ASR:** `qwen` dan `qwen_merge` **TETAP default** (WER turun -0,9% dan 1,2% relatif, syarat ≥ 10%; waktu 4,8 kali, syarat ≤ 1,5 kali).
- **`fw_hot` kandidat default:** WER setara, istilah tepat 34 → 43 dari 55, sisipan tidak naik, waktu sama. Perlu dikonfirmasi di split dev C sebelum menjadi bawaan.
- **`fw_merge` tidak dipakai:** WER naik 0,329 → 0,352.

**ASR live (R5.10, KNF-12):** 5 menit pertama rapat mitra #2 dialirkan per frame 250 ms ke `LiveSegmenter` (skrip lab `uji_live.py`, di luar repo).

| Mesin | Jeda final p50 / p95 / maks | Beban (waktu ASR / durasi) | Tambahan VRAM |
|---|---|---|---|
| faster-whisper small int8 (default) | 0,86 / 1,80 / 2,17 s | 0,28 | ~0,5 GB |
| Qwen3-ASR-0.6B bf16 | 1,08 / 1,88 / 2,22 s | 0,27 | ~1,9 GB |

Keduanya jauh di bawah batas pratinjau 10 detik. Mutu Qwen 0.6B tampak lebih dekat ke ucapan (faster-whisper small mengarang frasa seperti "Selamat tinggal"), tetapi hampir tanpa tanda baca, dan belum ada WER live. Qwen butuh `transformers==4.57.6`, sedangkan venv layanan memakai 5.x, jadi pemakaian di server live perlu proses atau venv terpisah. **Default live tetap faster-whisper small.**

# Keputusan final (16 Desember 2026)

Evaluasi awal di `eval/results/20261216_awal.md` (rapat mitra 2 dan rapat DPR 59,7 menit, PC GPU tim). Belum ada split dev C berlabel manusia. Data yang tersedia sudah konsisten dan memenuhi target yang bisa diukur, jadi keputusan dibekukan untuk rilis 0.3.0 (Expo dan serah terima).

| Komponen | Keputusan | Dasar |
|---|---|---|
| Pola pipeline | Diarize-then-transcribe, `short_segments: drop` | `merge` menaikkan WER 0,329 → 0,352 (benchmark 4 Des) |
| ASR batch | faster-whisper large-v3-turbo `int8_float16` | Qwen3-ASR-1.7B gagal aturan ganti: WER turun < 2% relatif (syarat ≥ 10%) dengan waktu 4,8 kali (syarat ≤ 1,5 kali) |
| Glosarium | `hotwords` faster-whisper **menjadi bawaan** | Istilah tepat 34 → 43 dari 55; WER 0,329 → 0,326 (4 Des) dan 0,306 → 0,300 (16 Des); butir bertanda 15,6% → 8%; tanpa tambahan waktu. Kembali ke perilaku lama: `candidates/asr_tanpa_hotwords.yaml` |
| LLM utama | `qwen3.5:9b` Q4, `think=false`, suhu 0 | `gemma4:12b` 1,7 kali lebih lambat pada tahap LLM; narasinya lebih panjang tetapi memuat pertentangan dan pengulangan (T8, 16 Des). Skema selalu valid pada keduanya |
| Pemeriksa konsistensi | `gemma4:12b` (tetap) | Salah tafsir 1 → 0 (0.2.0) |
| ASR live | faster-whisper `small` | Jeda final p95 1,8 detik (≤ 10 detik KNF-12); Qwen3-ASR-0.6B butuh venv terpisah |
| Kinerja | 59,7 menit selesai dalam 17,8 menit, puncak VRAM 9,7 GB | KNF-13 ≤ 20 menit |

**Batas keputusan:** WER terhadap acuan manusia (KNF-19), recall keputusan (KNF-20), DER, dan rubrik narasi (KNF-22) belum terukur. Setelah split dev C tersedia, jalankan ulang `eval/scripts/report.py` dan `services/ai/scripts/bench/asr_bench.py`. Bawaan hanya diganti bila aturan ganti terpenuhi, dan perubahannya dicatat sebagai bagian baru di ADR ini.

