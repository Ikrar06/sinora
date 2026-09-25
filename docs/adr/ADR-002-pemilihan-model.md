# ADR-002: Pemilihan model dan pola pipeline AI

- **Status:** Diusulkan (uji asap B); difinalkan C setelah benchmark T9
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
| Glosarium | Tidak dipakai sebagai `initial_prompt` | Parameter `hotwords` faster-whisper sebagai kandidat uji | Koreksi istilah di tahap `clean`: pencocokan fuzzy terhadap glosarium lalu dirapikan LLM, tanpa menambah fakta |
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
